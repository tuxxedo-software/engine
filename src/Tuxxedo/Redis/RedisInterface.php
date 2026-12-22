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

interface RedisInterface
{
    /**
     * @throws RedisException
     */
    public function connect(): void;

    /**
     * @throws RedisException
     */
    public function get(
        string $key,
    ): ?string;

    /**
     * @throws RedisException
     */
    public function exists(
        string $key,
    ): bool;

    /**
     * @throws RedisException
     */
    public function set(
        string $key,
        string $value,
        ?DurationInterface $ttl = null,
    ): void;

    /**
     * @throws RedisException
     */
    #[\NoDiscard]
    public function add(
        string $key,
        string $value,
        ?DurationInterface $ttl = null,
    ): bool;

    /**
     * @throws RedisException
     */
    public function increment(
        string $key,
        int $by,
        ?DurationInterface $ttl = null,
    ): int;

    /**
     * @throws RedisException
     */
    public function expire(
        string $key,
        DurationInterface $ttl,
    ): bool;

    /**
     * @throws RedisException
     */
    public function unlink(
        string ...$keys,
    ): int;

    /**
     * @return \Generator<int, string[]>
     *
     * @throws RedisException
     */
    public function scan(
        string $pattern,
        int $count = 1000,
    ): \Generator;
}
