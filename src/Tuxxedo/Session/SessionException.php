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

namespace Tuxxedo\Session;

use Tuxxedo\Exception;

class SessionException extends Exception
{
    /**
     * @codeCoverageIgnore
     */
    public static function fromCannotStart(): self
    {
        return new self(
            message: 'Unable to start session',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCannotStop(): self
    {
        return new self(
            message: 'Unable to stop session',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCannotFetchIdentifier(): self
    {
        return new self(
            message: 'Unable to fetch a valid session identifier',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCannotRegenerateIdentifier(): self
    {
        return new self(
            message: 'Unable to regenerate a valid session identifier',
        );
    }

    /**
     * @param class-string<\UnitEnum> $enum
     */
    public static function fromInvalidEnum(
        string $name,
        string $enum,
    ): self {
        return new self(
            message: \sprintf(
                'Unable to fetch "%s": enum "%s" is invalid or not suitable for this value',
                $name,
                $enum,
            ),
        );
    }

    public static function fromSameSiteNoneRequiresSecure(): self
    {
        return new self(
            message: 'Session cookie uses SameSite=None, which browsers only accept together with Secure',
        );
    }

    public static function fromMissingConfig(): self
    {
        return new self(
            message: 'Unable to create Redis session: no Redis session configuration is bound',
        );
    }

    public static function fromInvalidNamespace(): self
    {
        return new self(
            message: 'Redis session namespace must not be empty',
        );
    }

    public static function fromInvalidLifetime(
        int $lifetime,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid session lifetime %d: it must be greater than zero',
                $lifetime,
            ),
        );
    }

    public static function fromInvalidGrace(
        int $grace,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid session grace window %d: it must not be negative',
                $grace,
            ),
        );
    }

    public static function fromInvalidName(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid session name "%s": it must be a non-empty HTTP token',
                \addcslashes($name, "\0..\37\177"),
            ),
        );
    }

    public static function fromStorageError(
        string $operation,
        \Throwable $previous,
    ): self {
        return new self(
            message: \sprintf(
                'Session storage failed to %s: %s',
                $operation,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    public static function fromInvalidPayload(): self
    {
        return new self(
            message: 'Unable to decode the stored session data',
        );
    }
}
