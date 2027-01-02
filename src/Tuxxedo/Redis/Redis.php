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

namespace Tuxxedo\Redis;

use Tuxxedo\Temporal\DurationInterface;

class Redis implements RedisInterface
{
    private const int PX_LIMIT = 2_147_483_647;

    private ?\Redis $redis = null;

    /**
     * @throws RedisException
     */
    public function __construct(
        public readonly string $host = '127.0.0.1',
        public readonly int $port = 6379,
        public readonly int $database = 0,
        public readonly ?string $username = null,
        #[\SensitiveParameter] public readonly ?string $password = null,
        public readonly float $timeout = 2.0,
        public readonly bool $persistent = false,
        public readonly bool $tls = false,
        public readonly bool $tlsVerifyPeer = true,
    ) {
    }

    /**
     * @throws RedisException
     */
    private function connection(): \Redis
    {
        return $this->redis ??= $this->open();
    }

    /**
     * @throws RedisException
     */
    private function open(): \Redis
    {
        $redis = new \Redis();
        $host = $this->tls ? 'tls://' . $this->host : $this->host;
        $context = $this->tls
            ? [
                'stream' => [
                    'verify_peer' => $this->tlsVerifyPeer,
                    'verify_peer_name' => $this->tlsVerifyPeer,
                ],
            ]
            : null;

        try {
            $connected = $this->persistent
                ? @$redis->pconnect($host, $this->port, $this->timeout, $this->persistentId(), 0, 0.0, $context)
                : @$redis->connect($host, $this->port, $this->timeout, null, 0, 0.0, $context);

            if ($connected !== true) {
                // @codeCoverageIgnoreStart
                throw RedisException::fromConnectionFailure(
                    host: $this->host,
                    port: $this->port,
                    reason: 'unable to connect',
                );
                // @codeCoverageIgnoreEnd
            }

            if ($this->password !== null) {
                $credentials = $this->username !== null
                    ? [
                        $this->username,
                        $this->password,
                    ]
                    : $this->password;

                if ($redis->auth($credentials) !== true) {
                    // @codeCoverageIgnoreStart
                    throw RedisException::fromConnectionFailure(
                        host: $this->host,
                        port: $this->port,
                        reason: 'authentication failed',
                    );
                    // @codeCoverageIgnoreEnd
                }
            }

            if ($this->database !== 0 && $redis->select($this->database) !== true) {
                throw RedisException::fromConnectionFailure(
                    host: $this->host,
                    port: $this->port,
                    reason: 'unable to select database ' . $this->database,
                );
            }

            $redis->setOption(\Redis::OPT_SCAN, \Redis::SCAN_RETRY);
        } catch (\RedisException $exception) {
            throw RedisException::fromConnectionFailure(
                host: $this->host,
                port: $this->port,
                reason: $exception->getMessage(),
                previous: $exception,
            );
        }

        return $redis;
    }

    /**
     * @throws RedisException
     */
    private function persistentId(): string
    {
        return 'tuxxedo:' . $this->database . ':' . \hash('xxh3', ($this->username ?? '') . "\0" . ($this->password ?? ''));
    }

    private function milliseconds(
        string $key,
        DurationInterface $ttl,
    ): int {
        if (!$ttl->isPositive()) {
            throw RedisException::fromInvalidTtl($key);
        }

        return $ttl->seconds * 1000 + \intdiv($ttl->nanoseconds + 999_999, 1_000_000);
    }

    /**
     * @param array<string|int, mixed> $options
     * @return array<string|int, mixed>
     *
     * @throws RedisException
     */
    private function withTtl(
        string $key,
        array $options,
        ?DurationInterface $ttl,
    ): array {
        if ($ttl === null) {
            return $options;
        }

        $milliseconds = $this->milliseconds(
            key: $key,
            ttl: $ttl,
        );

        if ($milliseconds <= self::PX_LIMIT) {
            $options['px'] = $milliseconds;
        } else {
            $options['ex'] = \intdiv($milliseconds + 999, 1000);
        }

        return $options;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $callback
     * @return T
     *
     * @throws RedisException
     */
    private function guard(
        string $command,
        string $key,
        \Closure $callback,
    ): mixed {
        try {
            return $callback();
        } catch (\RedisException $exception) {
            // @codeCoverageIgnoreStart
            throw RedisException::fromCommandError(
                command: $command,
                key: $key,
                previous: $exception,
            );
            // @codeCoverageIgnoreEnd
        }
    }

    public function connect(): void
    {
        $this->connection();
    }

    public function get(
        string $key,
    ): ?string {
        return $this->guard(
            command: 'GET',
            key: $key,
            callback: function () use ($key): ?string {
                $value = $this->connection()->get($key);

                return \is_string($value)
                    ? $value
                    : null;
            },
        );
    }

    public function exists(
        string $key,
    ): bool {
        return $this->guard(
            command: 'EXISTS',
            key: $key,
            callback: function () use ($key): bool {
                $count = $this->connection()->exists($key);

                return \is_int($count) && $count > 0;
            },
        );
    }

    public function set(
        string $key,
        string $value,
        ?DurationInterface $ttl = null,
    ): void {
        $options = $this->withTtl(
            key: $key,
            options: [],
            ttl: $ttl,
        );

        $stored = $this->guard(
            command: 'SET',
            key: $key,
            callback: function () use ($key, $value, $options): mixed {
                $redis = $this->connection();

                $redis->clearLastError();

                return $redis->set($key, $value, $options);
            },
        );

        if ($stored !== true) {
            // @codeCoverageIgnoreStart
            throw RedisException::fromCommandFailure(
                command: 'SET',
                key: $key,
                reason: $this->connection()->getLastError(),
            );
            // @codeCoverageIgnoreEnd
        }
    }

    #[\NoDiscard]
    public function add(
        string $key,
        string $value,
        ?DurationInterface $ttl = null,
    ): bool {
        $options = $this->withTtl(
            key: $key,
            options: [
                'nx',
            ],
            ttl: $ttl,
        );

        return $this->guard(
            command: 'SET',
            key: $key,
            callback: fn (): bool => $this->connection()->set($key, $value, $options) === true,
        );
    }

    public function increment(
        string $key,
        int $by,
        ?DurationInterface $ttl = null,
    ): int {
        $options = $ttl !== null
            ? $this->withTtl(
                key: $key,
                options: [
                    'nx',
                ],
                ttl: $ttl,
            )
            : null;

        return $this->guard(
            command: 'INCRBY',
            key: $key,
            callback: function () use ($key, $by, $options): int {
                $redis = $this->connection();

                $redis->clearLastError();

                if ($options === null) {
                    $result = $redis->incrBy($key, $by);
                } else {
                    $redis->multi();
                    $redis->set($key, '0', $options);
                    $redis->incrBy($key, $by);

                    $results = $redis->exec();
                    $result = \is_array($results) ? ($results[1] ?? false) : false;
                }

                if (!\is_int($result)) {
                    throw RedisException::fromIncrementFailure(
                        key: $key,
                        reason: $redis->getLastError(),
                    );
                }

                return $result;
            },
        );
    }

    public function expire(
        string $key,
        DurationInterface $ttl,
    ): bool {
        $milliseconds = $this->milliseconds(
            key: $key,
            ttl: $ttl,
        );

        if ($milliseconds <= self::PX_LIMIT) {
            return $this->guard(
                command: 'PEXPIRE',
                key: $key,
                callback: fn (): bool => $this->connection()->pexpire($key, $milliseconds) === true,
            );
        }

        $seconds = \intdiv($milliseconds + 999, 1000);

        return $this->guard(
            command: 'EXPIRE',
            key: $key,
            callback: fn (): bool => $this->connection()->expire($key, $seconds) === true,
        );
    }

    public function unlink(
        string ...$keys,
    ): int {
        $keys = \array_values($keys);

        if ($keys === []) {
            return 0;
        }

        return $this->guard(
            command: 'UNLINK',
            key: $keys[0],
            callback: function () use ($keys): int {
                $count = $this->connection()->unlink($keys);

                return \is_int($count)
                    ? $count
                    : 0;
            },
        );
    }

    public function scan(
        string $pattern,
        int $count = 1000,
    ): \Generator {
        $iterator = null;

        do {
            $keys = $this->guard(
                command: 'SCAN',
                key: $pattern,
                callback: function () use (&$iterator, $pattern, $count): mixed {
                    return $this->connection()->scan($iterator, $pattern, $count);
                },
            );

            if (\is_array($keys) && $keys !== []) {
                yield \array_values($keys);
            }
        } while ($iterator > 0);
    }
}
