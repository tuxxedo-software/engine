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

namespace Support\Redis;

use Tuxxedo\Redis\RedisException;
use Tuxxedo\Redis\RedisInterface;
use Tuxxedo\Temporal\DurationInterface;

class StubRedis implements RedisInterface
{
    /**
     * @var array<string, string>
     */
    public array $values = [];

    /**
     * @var array<string, DurationInterface>
     */
    public array $ttls = [];

    /**
     * @var list<string>
     */
    public array $calls = [];

    public int $addFailures = 0;
    public bool $failing = false;

    private function record(
        string $command,
    ): void {
        if ($this->failing) {
            throw RedisException::fromConnectionFailure(
                host: 'stub',
                port: 0,
                reason: 'failing',
            );
        }

        $this->calls[] = $command;
    }

    public function connect(): void
    {
        $this->record('CONNECT');
    }

    public function get(
        string $key,
    ): ?string {
        $this->record('GET');

        return $this->values[$key] ?? null;
    }

    public function exists(
        string $key,
    ): bool {
        $this->record('EXISTS');

        return \array_key_exists($key, $this->values);
    }

    public function set(
        string $key,
        string $value,
        ?DurationInterface $ttl = null,
    ): void {
        $this->record('SET');

        $this->values[$key] = $value;

        unset($this->ttls[$key]);

        if ($ttl !== null) {
            $this->ttls[$key] = $ttl;
        }
    }

    public function add(
        string $key,
        string $value,
        ?DurationInterface $ttl = null,
    ): bool {
        $this->record('ADD');

        if ($this->addFailures > 0) {
            $this->addFailures--;

            return false;
        }

        if (\array_key_exists($key, $this->values)) {
            return false;
        }

        $this->values[$key] = $value;

        if ($ttl !== null) {
            $this->ttls[$key] = $ttl;
        }

        return true;
    }

    public function increment(
        string $key,
        int $by,
        ?DurationInterface $ttl = null,
    ): int {
        $this->record('INCRBY');

        $value = (int) ($this->values[$key] ?? '0') + $by;

        $this->values[$key] = (string) $value;

        return $value;
    }

    public function expire(
        string $key,
        DurationInterface $ttl,
    ): bool {
        $this->record('EXPIRE');

        if (!\array_key_exists($key, $this->values)) {
            return false;
        }

        $this->ttls[$key] = $ttl;

        return true;
    }

    public function unlink(
        string ...$keys,
    ): int {
        $this->record('UNLINK');

        $count = 0;

        foreach ($keys as $key) {
            if (\array_key_exists($key, $this->values)) {
                unset($this->values[$key], $this->ttls[$key]);

                $count++;
            }
        }

        return $count;
    }

    public function scan(
        string $pattern,
        int $count = 1000,
    ): \Generator {
        $this->record('SCAN');

        $keys = \array_values(
            \array_filter(
                \array_keys($this->values),
                static fn (string $key): bool => \fnmatch($pattern, $key),
            ),
        );

        if ($keys !== []) {
            yield $keys;
        }
    }
}
