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

namespace Tuxxedo\Session\Adapter;

use Tuxxedo\Redis\Redis;
use Tuxxedo\Redis\RedisException;
use Tuxxedo\Redis\RedisInterface;
use Tuxxedo\Session\Config\RedisSessionConfigInterface;
use Tuxxedo\Session\SessionAdapterInterface;
use Tuxxedo\Session\SessionException;
use Tuxxedo\Temporal\Duration;

class RedisSessionAdapter implements SessionAdapterInterface
{
    private const string IDENTIFIER_PATTERN = '/\A[0-9a-f]{64}\z/';

    private ?string $requestedIdentifier = null;
    private ?string $identifier = null;
    private bool $started = false;
    private bool $persisted = false;
    private bool $changed = false;
    private bool $stopped = false;

    /**
     * @var array<mixed>
     */
    private array $data = [];

    final public function __construct(
        public readonly RedisInterface $redis,
        public readonly RedisSessionConfigInterface $config,
    ) {
    }

    /**
     * @throws SessionException
     */
    public static function createFromConfig(
        RedisSessionConfigInterface $config,
    ): static {
        try {
            $redis = new Redis(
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
            throw SessionException::fromStorageError(
                operation: 'connect',
                previous: $exception,
            );
            // @codeCoverageIgnoreEnd
        }

        return new static(
            redis: $redis,
            config: $config,
        );
    }

    /**
     * @template T
     *
     * @param \Closure(): T $callback
     * @return T
     *
     * @throws SessionException
     */
    private function storage(
        string $operation,
        \Closure $callback,
    ): mixed {
        try {
            return $callback();
        } catch (RedisException $exception) {
            throw SessionException::fromStorageError(
                operation: $operation,
                previous: $exception,
            );
        }
    }

    private function key(
        string $identifier,
    ): string {
        return $this->config->namespace . $identifier;
    }

    private function newIdentifier(): string
    {
        return \bin2hex(\random_bytes(32));
    }

    private function encode(): string
    {
        return \serialize($this->data);
    }

    /**
     * @return array<mixed>
     *
     * @throws SessionException
     */
    private function decode(
        string $payload,
    ): array {
        $data = @\unserialize($payload);

        if (!\is_array($data)) {
            throw SessionException::fromInvalidPayload();
        }

        return $data;
    }

    /**
     * @throws SessionException
     */
    private function startCheck(): void
    {
        if ($this->started) {
            return;
        }

        $this->start();
    }

    public function load(
        ?string $identifier,
    ): static {
        $this->requestedIdentifier = $identifier !== null && \preg_match(self::IDENTIFIER_PATTERN, $identifier) === 1
            ? $identifier
            : null;

        $this->identifier = null;
        $this->started = false;
        $this->persisted = false;
        $this->changed = false;
        $this->stopped = false;
        $this->data = [];

        return $this;
    }

    /**
     * @throws SessionException
     */
    public function save(): ?string
    {
        if ($this->stopped) {
            return null;
        }

        $lifetime = Duration::fromSeconds($this->config->lifetime);

        if (!$this->started) {
            $requestedIdentifier = $this->requestedIdentifier;

            if ($requestedIdentifier === null) {
                return null;
            }

            $alive = $this->storage(
                operation: 'save',
                callback: fn (): bool => $this->redis->expire(
                    key: $this->key($requestedIdentifier),
                    ttl: $lifetime,
                ),
            );

            return $alive
                ? $requestedIdentifier
                : null;
        }

        $identifier = $this->getIdentifier();

        if ($this->changed) {
            $this->storage(
                operation: 'save',
                callback: function () use ($identifier, $lifetime): void {
                    $this->redis->set(
                        key: $this->key($identifier),
                        value: $this->encode(),
                        ttl: $lifetime,
                    );
                },
            );

            $this->persisted = true;
            $this->changed = false;

            return $identifier;
        }

        if (!$this->persisted) {
            return null;
        }

        $alive = $this->storage(
            operation: 'save',
            callback: fn (): bool => $this->redis->expire(
                key: $this->key($identifier),
                ttl: $lifetime,
            ),
        );

        return $alive
            ? $identifier
            : null;
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function start(): static
    {
        if ($this->started) {
            return $this;
        }

        $requestedIdentifier = $this->requestedIdentifier;
        $payload = null;

        if ($requestedIdentifier !== null) {
            $payload = $this->storage(
                operation: 'start',
                callback: fn (): ?string => $this->redis->get($this->key($requestedIdentifier)),
            );
        }

        if ($requestedIdentifier !== null && $payload !== null) {
            $this->identifier = $requestedIdentifier;
            $this->data = $this->decode($payload);
            $this->persisted = true;
        } else {
            $this->identifier = $this->newIdentifier();
            $this->data = [];
            $this->persisted = false;
        }

        $this->started = true;
        $this->changed = false;
        $this->stopped = false;

        return $this;
    }

    public function stop(): static
    {
        $identifier = $this->identifier ?? $this->requestedIdentifier;

        if ($identifier !== null) {
            $this->storage(
                operation: 'stop',
                callback: fn (): int => $this->redis->unlink($this->key($identifier)),
            );
        }

        $this->requestedIdentifier = null;
        $this->identifier = null;
        $this->started = false;
        $this->persisted = false;
        $this->changed = false;
        $this->stopped = true;
        $this->data = [];

        return $this;
    }

    public function restart(): static
    {
        return $this->stop()->start();
    }

    public function unset(): static
    {
        $this->startCheck();

        $this->data = [];
        $this->changed = true;

        return $this;
    }

    public function getIdentifier(): string
    {
        $this->startCheck();

        return $this->identifier ?? throw SessionException::fromCannotFetchIdentifier();
    }

    public function regenerateIdentifier(): static
    {
        $previousIdentifier = $this->getIdentifier();
        $lifetime = Duration::fromSeconds($this->config->lifetime);
        $payload = $this->encode();

        do {
            $identifier = $this->newIdentifier();

            $added = $this->storage(
                operation: 'regenerate',
                callback: fn (): bool => $this->redis->add(
                    key: $this->key($identifier),
                    value: $payload,
                    ttl: $lifetime,
                ),
            );
        } while (!$added);

        if ($this->persisted) {
            $this->storage(
                operation: 'regenerate',
                callback: fn (): mixed => $this->config->grace > 0
                    ? $this->redis->expire(
                        key: $this->key($previousIdentifier),
                        ttl: Duration::fromSeconds($this->config->grace),
                    )
                    : $this->redis->unlink($this->key($previousIdentifier)),
            );
        }

        $this->identifier = $identifier;
        $this->persisted = true;
        $this->changed = false;

        return $this;
    }

    public function remove(
        string $name,
    ): void {
        $this->startCheck();

        unset($this->data[$name]);

        $this->changed = true;
    }

    public function has(
        string $name,
    ): bool {
        $this->startCheck();

        return \array_key_exists($name, $this->data);
    }

    public function set(
        string $name,
        mixed $value,
    ): static {
        $this->startCheck();

        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof \UnitEnum) {
            $value = $value->name;
        }

        $this->data[$name] = $value;
        $this->changed = true;

        return $this;
    }

    public function all(): array
    {
        $this->startCheck();

        return $this->data;
    }

    public function getRaw(
        string $name,
        mixed $default = null,
    ): mixed {
        $this->startCheck();

        if (!\array_key_exists($name, $this->data)) {
            return $default;
        }

        return $this->data[$name];
    }
}
