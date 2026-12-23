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

use Tuxxedo\Security\Crypto\Base64Url;
use Tuxxedo\Security\Crypto\CryptoException;

class TextEncrypter implements EncrypterInterface
{
    public function __construct(
        public readonly EncrypterInterface $encrypter,
    ) {
    }

    public function encrypt(
        #[\SensitiveParameter] string $plaintext,
        string $purpose,
        string $context = '',
    ): string {
        return Base64Url::encode(
            $this->encrypter->encrypt(
                plaintext: $plaintext,
                purpose: $purpose,
                context: $context,
            ),
        );
    }

    public function decrypt(
        string $payload,
        string $purpose,
        string $context = '',
    ): string {
        return $this->encrypter->decrypt(
            payload: self::decode($payload),
            purpose: $purpose,
            context: $context,
        );
    }

    public function needsReEncryption(
        string $payload,
    ): bool {
        return $this->encrypter->needsReEncryption(
            payload: self::decode($payload),
        );
    }

    public function reEncrypt(
        string $payload,
        string $purpose,
        string $context = '',
    ): string {
        return Base64Url::encode(
            $this->encrypter->reEncrypt(
                payload: self::decode($payload),
                purpose: $purpose,
                context: $context,
            ),
        );
    }

    /**
     * @throws EncryptionException
     */
    private static function decode(
        string $payload,
    ): string {
        try {
            return Base64Url::decode($payload);
        } catch (CryptoException $exception) {
            throw EncryptionException::fromMalformedPayload(
                previous: $exception,
            );
        }
    }
}
