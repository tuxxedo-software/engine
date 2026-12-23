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

namespace Tuxxedo\Security\Encryption;

use Tuxxedo\Exception;

class EncryptionException extends Exception
{
    public static function fromInvalidKeyId(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'Encryption key id %d is outside the unsigned 32-bit range',
                $id,
            ),
        );
    }

    public static function fromInvalidKeyLength(
        int $id,
        int $expectedBytes,
        int $actualBytes,
    ): self {
        return new self(
            message: \sprintf(
                'Encryption key %d must be %d bytes, got %d',
                $id,
                $expectedBytes,
                $actualBytes,
            ),
        );
    }

    public static function fromInvalidKeyEncoding(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'Encryption key %d is not valid base64url encoded data',
                $id,
            ),
        );
    }

    public static function fromDuplicateKeyId(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'Encryption key id %d appears more than once in the key ring',
                $id,
            ),
        );
    }

    public static function fromUnknownCurrentKey(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'The current encryption key %d is not in the key ring',
                $id,
            ),
        );
    }

    public static function fromUnknownKeyId(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'Encryption key %d is not in the key ring',
                $id,
            ),
        );
    }

    public static function fromEmptyPurpose(): self
    {
        return new self(
            message: 'An encryption purpose must not be empty',
        );
    }

    public static function fromMalformedPayload(
        ?\Throwable $previous = null,
    ): self {
        return new self(
            message: 'The encrypted payload is malformed or truncated',
            previous: $previous,
        );
    }

    public static function fromUnsupportedVersion(
        int $version,
    ): self {
        return new self(
            message: \sprintf(
                'Encrypted payload version %d is not supported',
                $version,
            ),
        );
    }

    public static function fromUnknownAlgorithm(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'Encrypted payload uses unknown algorithm id %d',
                $id,
            ),
        );
    }

    public static function fromKeyAlgorithmMismatch(
        int $id,
    ): self {
        return new self(
            message: \sprintf(
                'Encrypted payload names a different algorithm than encryption key %d',
                $id,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromEncryptionFailed(): self
    {
        return new self(
            message: 'Encryption failed',
        );
    }

    public static function fromDecryptionFailed(): self
    {
        return new self(
            message: 'Decryption failed: the payload, purpose or context does not match',
        );
    }

    public static function fromMissingConfig(): self
    {
        return new self(
            message: 'Encryption requires an EncryptionConfigInterface to be bound in the container',
        );
    }
}
