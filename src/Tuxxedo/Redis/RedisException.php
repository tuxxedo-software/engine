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

use Tuxxedo\Exception;

class RedisException extends Exception
{
    public static function fromConnectionFailure(
        string $host,
        int $port,
        string $reason,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: \sprintf(
                'Unable to connect to Redis at %s:%d: %s',
                $host,
                $port,
                $reason,
            ),
            previous: $previous,
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCommandFailure(
        string $command,
        string $key,
        ?string $reason = null,
    ): self {
        $message = \sprintf(
            'Redis command %s failed for key "%s"',
            $command,
            $key,
        );

        return new self(
            message: $reason === null || $reason === ''
                ? $message
                : $message . ': ' . $reason,
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCommandError(
        string $command,
        string $key,
        \Throwable $previous,
    ): self {
        return new self(
            message: \sprintf(
                'Redis command %s failed for key "%s": %s',
                $command,
                $key,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    public static function fromIncrementFailure(
        string $key,
        ?string $reason = null,
    ): self {
        $message = \sprintf(
            'Redis command INCRBY failed for key "%s"',
            $key,
        );

        return new self(
            message: $reason === null || $reason === ''
                ? $message
                : $message . ': ' . $reason,
        );
    }

    public static function fromInvalidTtl(
        string $key,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid TTL for Redis key "%s": the duration must be positive',
                $key,
            ),
        );
    }
}
