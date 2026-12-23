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

namespace Tuxxedo\Security\Crypto\Aead;

use Tuxxedo\Security\Crypto\CryptoException;

class XChaCha20Poly1305
{
    final public const int KEY_LENGTH = 32;
    final public const int NONCE_LENGTH = 24;
    final public const int TAG_LENGTH = 16;

    private const string ALGORITHM = 'XChaCha20-Poly1305';

    /**
     * @throws CryptoException
     */
    public static function encrypt(
        #[\SensitiveParameter] string $key,
        string $nonce,
        #[\SensitiveParameter] string $plaintext,
        string $additionalData = '',
    ): AeadResult {
        self::assertKeyLength($key);
        self::assertNonceLength($nonce);

        $sealed = \sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            message: $plaintext,
            additional_data: $additionalData,
            nonce: $nonce,
            key: $key,
        );

        return new AeadResult(
            ciphertext: \substr($sealed, 0, -self::TAG_LENGTH),
            tag: \substr($sealed, -self::TAG_LENGTH),
        );
    }

    /**
     * @throws CryptoException
     */
    public static function decrypt(
        #[\SensitiveParameter] string $key,
        string $nonce,
        string $ciphertext,
        string $tag,
        string $additionalData = '',
    ): string {
        self::assertKeyLength($key);
        self::assertNonceLength($nonce);

        $tagLength = \strlen($tag);

        if ($tagLength !== self::TAG_LENGTH) {
            throw CryptoException::fromInvalidTagLength(
                algorithm: self::ALGORITHM,
                expectedBytes: self::TAG_LENGTH,
                actualBytes: $tagLength,
            );
        }

        $plaintext = \sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            ciphertext: $ciphertext . $tag,
            additional_data: $additionalData,
            nonce: $nonce,
            key: $key,
        );

        if ($plaintext === false) {
            throw CryptoException::fromDecryptionFailed(
                algorithm: self::ALGORITHM,
            );
        }

        return $plaintext;
    }

    /**
     * @throws CryptoException
     */
    private static function assertKeyLength(
        #[\SensitiveParameter] string $key,
    ): void {
        $keyLength = \strlen($key);

        if ($keyLength !== self::KEY_LENGTH) {
            throw CryptoException::fromInvalidSymmetricKeyLength(
                algorithm: self::ALGORITHM,
                expectedBytes: \strval(self::KEY_LENGTH),
                actualBytes: $keyLength,
            );
        }
    }

    /**
     * @throws CryptoException
     */
    private static function assertNonceLength(
        string $nonce,
    ): void {
        $nonceLength = \strlen($nonce);

        if ($nonceLength !== self::NONCE_LENGTH) {
            throw CryptoException::fromInvalidNonceLength(
                algorithm: self::ALGORITHM,
                expectedBytes: self::NONCE_LENGTH,
                actualBytes: $nonceLength,
            );
        }
    }
}
