<?php

/**
 * Tuxxedo Engine
 *
 * This file is part of the Tuxxedo Engine framework and is licensed under
 * the MIT license.
 *
 * Copyright (C) 2026 Kalle Sommer Nielsen <kalle@php.net>
 */

declare(strict_types=1);

namespace Tuxxedo\Cache\Driver\Redis;

use Tuxxedo\Cache\CacheException;
use Tuxxedo\Cache\Config\CacheDriverConfigInterface;
use Tuxxedo\Cache\Driver\CacheDriverInterface;
use Tuxxedo\Cache\Driver\Redis\Config\RedisCacheDriverConfigInterface;
use Tuxxedo\Container\ContainerInterface;
use Tuxxedo\Redis\Redis;
use Tuxxedo\Redis\RedisException;
use Tuxxedo\Redis\RedisInterface;
use Tuxxedo\Temporal\DurationInterface;

class RedisCacheDriver implements CacheDriverInterface
{
    private const string NAME = 'redis';
    private const int SCAN_BATCH = 1000;

    public readonly string $namespace;
    private readonly RedisInterface $redis;

    /**
     * @throws CacheException
     */
    public function __construct(
        public readonly RedisCacheDriverConfigInterface $config,
    ) {
        try {
            $this->redis = new Redis(
                host: $config->host,
                port: $config->port,
                database: $config->database,
                username: $config->username,
                password: $config->password,
                timeout: $config->timeout,
                persistent: $config->persistent,
                tls: $config->tls,
                tlsVerifyPeer: $config->tlsVerifyPeer,
            );
        } catch (RedisException $exception) {
            // @codeCoverageIgnoreStart
            throw CacheException::fromDriverUnavailable(
                driver: self::NAME,
                reason: $exception->getMessage(),
            );
            // @codeCoverageIgnoreEnd
        }

        $this->namespace = $config->namespace;
    }

    public static function create(
        ContainerInterface $container,
        CacheDriverConfigInterface $config,
    ): self {
        if (!$config instanceof RedisCacheDriverConfigInterface) {
            // @codeCoverageIgnoreStart
            throw CacheException::fromInvalidDriverConfig(
                driver: self::NAME,
                expected: RedisCacheDriverConfigInterface::class,
                actual: $config::class,
            );
            // @codeCoverageIgnoreEnd
        }

        return new self($config);
    }

    /**
     * @throws CacheException
     */
    private function redis(): RedisInterface
    {
        try {
            $this->redis->connect();
        } catch (RedisException $exception) {
            throw CacheException::fromDriverUnavailable(
                driver: self::NAME,
                reason: $exception->getMessage(),
            );
        }

        return $this->redis;
    }

    /**
     * @param int|float|string|bool|array<mixed>|object $value
     */
    private function encode(
        int|float|string|bool|array|object $value,
    ): string {
        if (\is_int($value)) {
            return (string) $value;
        }

        return \serialize($value);
    }

    /**
     * @return int|float|string|bool|array<mixed>|object
     *
     * @throws CacheException
     */
    private function decode(
        string $key,
        string $payload,
    ): int|float|string|bool|array|object {
        if (\preg_match('/\A-?[0-9]+\z/', $payload) === 1 && (string) (int) $payload === $payload) {
            return (int) $payload;
        }

        $value = @\unserialize($payload);

        if (
            ($value === false && $payload !== 'b:0;') ||
            (
                !\is_int($value) &&
                !\is_float($value) &&
                !\is_string($value) &&
                !\is_bool($value) &&
                !\is_array($value) &&
                !\is_object($value)
            )
        ) {
            throw CacheException::fromDriverFailure(
                driver: self::NAME,
                operation: 'decode',
                key: $key,
            );
        }

        return $value;
    }

    /**
     * @throws CacheException
     */
    private function incrementBy(
        string $key,
        int $delta,
        ?DurationInterface $ttl,
        string $operation,
    ): int {
        $redis = $this->redis();
        $fullKey = $this->namespace . $key;

        try {
            return $redis->increment(
                key: $fullKey,
                by: $delta,
                ttl: $ttl,
            );
        } catch (RedisException $exception) {
            $current = $redis->get($fullKey);

            if (\is_string($current)) {
                if (\preg_match('/\A-?[0-9]+\z/', $current) === 1) {
                    throw CacheException::fromCounterOverflow(
                        key: $key,
                        operation: $operation,
                    );
                }

                throw CacheException::fromTypeMismatch(
                    key: $key,
                    expected: 'int',
                    actual: 'a non-integer value',
                );
            }

            // @codeCoverageIgnoreStart
            throw CacheException::fromDriverFailure(
                driver: self::NAME,
                operation: $operation,
                key: $key,
                reason: $exception->getMessage(),
            );
            // @codeCoverageIgnoreEnd
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $callback
     * @return T
     *
     * @throws CacheException
     */
    private function guard(
        string $operation,
        string $key,
        \Closure $callback,
    ): mixed {
        try {
            return $callback();
        } catch (RedisException $exception) {
            // @codeCoverageIgnoreStart
            throw CacheException::fromDriverError(
                driver: self::NAME,
                operation: $operation,
                key: $key,
                previous: $exception,
            );
            // @codeCoverageIgnoreEnd
        }
    }

    public function fetch(
        string $key,
    ): int|float|string|bool|array|object|null {
        return $this->guard(
            operation: 'fetch',
            key: $key,
            callback: function () use ($key): int|float|string|bool|array|object|null {
                $payload = $this->redis()->get($this->namespace . $key);

                if ($payload === null) {
                    return null;
                }

                return $this->decode(
                    key: $key,
                    payload: $payload,
                );
            },
        );
    }

    public function exists(
        string $key,
    ): bool {
        return $this->guard(
            operation: 'check',
            key: $key,
            callback: fn (): bool => $this->redis()->exists($this->namespace . $key),
        );
    }

    public function store(
        string $key,
        int|float|string|bool|array|object $value,
        ?DurationInterface $ttl,
    ): void {
        $this->guard(
            operation: 'store',
            key: $key,
            callback: function () use ($key, $value, $ttl): void {
                $this->redis()->set(
                    key: $this->namespace . $key,
                    value: $this->encode($value),
                    ttl: $ttl,
                );
            },
        );
    }

    #[\NoDiscard]
    public function add(
        string $key,
        int|float|string|bool|array|object $value,
        ?DurationInterface $ttl,
    ): bool {
        return $this->guard(
            operation: 'add',
            key: $key,
            callback: fn (): bool => $this->redis()->add(
                key: $this->namespace . $key,
                value: $this->encode($value),
                ttl: $ttl,
            ),
        );
    }

    public function increment(
        string $key,
        int $by,
        ?DurationInterface $ttl,
    ): int {
        return $this->guard(
            operation: 'increment',
            key: $key,
            callback: fn (): int => $this->incrementBy(
                key: $key,
                delta: $by,
                ttl: $ttl,
                operation: 'increment',
            ),
        );
    }

    public function decrement(
        string $key,
        int $by,
        ?DurationInterface $ttl,
    ): int {
        return $this->guard(
            operation: 'decrement',
            key: $key,
            callback: fn (): int => $this->incrementBy(
                key: $key,
                delta: -$by,
                ttl: $ttl,
                operation: 'decrement',
            ),
        );
    }

    public function remove(
        string $key,
    ): void {
        $this->guard(
            operation: 'remove',
            key: $key,
            callback: fn (): int => $this->redis()->unlink($this->namespace . $key),
        );
    }

    public function clear(
        string $prefix,
    ): void {
        $this->guard(
            operation: 'clear',
            key: $prefix . '*',
            callback: function () use ($prefix): void {
                $redis = $this->redis();
                $pattern = \addcslashes($this->namespace . $prefix, '*?[]\\') . '*';

                foreach ($redis->scan($pattern, self::SCAN_BATCH) as $keys) {
                    $redis->unlink(...$keys);
                }
            },
        );
    }
}
