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

namespace Tuxxedo\Security\Jwt\ContentEncryption;

use Tuxxedo\Security\Crypto\Aead\AesGcm;
use Tuxxedo\Security\Crypto\CryptoException;
use Tuxxedo\Security\Jwt\ContentEncryptionAlgorithm;
use Tuxxedo\Security\Jwt\JwtException;

class AesGcmContentDecrypter implements ContentDecrypterInterface
{
    private readonly ContentEncryptionAlgorithm $algorithm;

    /**
     * @throws JwtException
     */
    public function __construct(
        ContentEncryptionAlgorithm $algorithm,
    ) {
        $this->algorithm = match ($algorithm) {
            ContentEncryptionAlgorithm::A128GCM, ContentEncryptionAlgorithm::A192GCM, ContentEncryptionAlgorithm::A256GCM => $algorithm,
            default => throw JwtException::fromUnexpectedAlgorithm(
                context: self::class,
                algorithm: $algorithm->identifier(),
            ),
        };
    }

    public function decrypt(
        string $ciphertext,
        string $initializationVector,
        string $authenticationTag,
        #[\SensitiveParameter] string $contentEncryptionKey,
        string $additionalAuthenticatedData,
    ): string {
        $actual = \strlen($contentEncryptionKey);

        if ($actual !== $this->algorithm->keyLengthBytes()) {
            throw JwtException::fromInvalidSymmetricKeyLength(
                algorithm: $this->algorithm->identifier(),
                expectedBytes: \strval($this->algorithm->keyLengthBytes()),
                actualBytes: $actual,
            );
        }

        try {
            return AesGcm::decrypt(
                key: $contentEncryptionKey,
                nonce: $initializationVector,
                ciphertext: $ciphertext,
                tag: $authenticationTag,
                additionalData: $additionalAuthenticatedData,
            );
        } catch (CryptoException $exception) {
            throw JwtException::fromCryptoFailure(
                previous: $exception,
            );
        }
    }
}
