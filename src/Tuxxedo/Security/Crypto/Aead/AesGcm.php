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

class AesGcm
{
    final public const int NONCE_LENGTH = 12;
    final public const int TAG_LENGTH = 16;

    private const string ALGORITHM = 'AES-GCM';

    /**
     * @throws CryptoException
     */
    public static function encrypt(
        #[\SensitiveParameter] string $key,
        string $nonce,
        #[\SensitiveParameter] string $plaintext,
        string $additionalData = '',
    ): AeadResult {
        $cipher = self::cipherForKey($key);

        self::assertNonceLength($nonce);

        $tag = '';
        $ciphertext = \openssl_encrypt(
            data: $plaintext,
            cipher_algo: $cipher,
            passphrase: $key,
            options: \OPENSSL_RAW_DATA,
            iv: $nonce,
            tag: $tag,
            aad: $additionalData,
            tag_length: self::TAG_LENGTH,
        );

        if ($ciphertext === false || $tag === null) {
            // @codeCoverageIgnoreStart
            throw CryptoException::fromEncryptionFailure(
                context: self::class,
            );
            // @codeCoverageIgnoreEnd
        }

        return new AeadResult(
            ciphertext: $ciphertext,
            tag: $tag,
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
        $cipher = self::cipherForKey($key);

        self::assertNonceLength($nonce);

        $tagLength = \strlen($tag);

        if ($tagLength !== self::TAG_LENGTH) {
            throw CryptoException::fromInvalidTagLength(
                algorithm: self::ALGORITHM,
                expectedBytes: self::TAG_LENGTH,
                actualBytes: $tagLength,
            );
        }

        $plaintext = \openssl_decrypt(
            data: $ciphertext,
            cipher_algo: $cipher,
            passphrase: $key,
            options: \OPENSSL_RAW_DATA,
            iv: $nonce,
            tag: $tag,
            aad: $additionalData,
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
    private static function cipherForKey(
        #[\SensitiveParameter] string $key,
    ): string {
        return match (\strlen($key)) {
            16 => 'aes-128-gcm',
            24 => 'aes-192-gcm',
            32 => 'aes-256-gcm',
            default => throw CryptoException::fromInvalidSymmetricKeyLength(
                algorithm: self::ALGORITHM,
                expectedBytes: '16, 24, or 32',
                actualBytes: \strlen($key),
            ),
        };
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
