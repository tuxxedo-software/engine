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

class AesCbcHmac
{
    final public const int NONCE_LENGTH = 16;

    private const string ALGORITHM = 'AES-CBC-HMAC-SHA2';

    /**
     * @throws CryptoException
     */
    public static function encrypt(
        #[\SensitiveParameter] string $key,
        string $nonce,
        #[\SensitiveParameter] string $plaintext,
        string $additionalData = '',
    ): AeadResult {
        [$cipher, $hashAlgorithm, $tagLength] = self::parametersForKey($key);

        self::assertNonceLength($nonce);

        $halfKeyLength = \intdiv(\strlen($key), 2);
        $macKey = \substr($key, 0, $halfKeyLength);
        $encryptionKey = \substr($key, $halfKeyLength);

        $ciphertext = \openssl_encrypt(
            data: $plaintext,
            cipher_algo: $cipher,
            passphrase: $encryptionKey,
            options: \OPENSSL_RAW_DATA,
            iv: $nonce,
        );

        if ($ciphertext === false) {
            // @codeCoverageIgnoreStart
            throw CryptoException::fromEncryptionFailure(
                context: self::class,
            );
            // @codeCoverageIgnoreEnd
        }

        return new AeadResult(
            ciphertext: $ciphertext,
            tag: self::tag(
                hashAlgorithm: $hashAlgorithm,
                macKey: $macKey,
                nonce: $nonce,
                ciphertext: $ciphertext,
                additionalData: $additionalData,
                tagLength: $tagLength,
            ),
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
        [$cipher, $hashAlgorithm, $tagLength] = self::parametersForKey($key);

        self::assertNonceLength($nonce);

        $actualTagLength = \strlen($tag);

        if ($actualTagLength !== $tagLength) {
            throw CryptoException::fromInvalidTagLength(
                algorithm: self::ALGORITHM,
                expectedBytes: $tagLength,
                actualBytes: $actualTagLength,
            );
        }

        $halfKeyLength = \intdiv(\strlen($key), 2);
        $macKey = \substr($key, 0, $halfKeyLength);
        $encryptionKey = \substr($key, $halfKeyLength);
        $expectedTag = self::tag(
            hashAlgorithm: $hashAlgorithm,
            macKey: $macKey,
            nonce: $nonce,
            ciphertext: $ciphertext,
            additionalData: $additionalData,
            tagLength: $tagLength,
        );

        if (!\hash_equals($expectedTag, $tag)) {
            throw CryptoException::fromDecryptionFailed(
                algorithm: self::ALGORITHM,
            );
        }

        $plaintext = \openssl_decrypt(
            data: $ciphertext,
            cipher_algo: $cipher,
            passphrase: $encryptionKey,
            options: \OPENSSL_RAW_DATA,
            iv: $nonce,
        );

        if ($plaintext === false) {
            // @codeCoverageIgnoreStart
            throw CryptoException::fromDecryptionFailed(
                algorithm: self::ALGORITHM,
            );
            // @codeCoverageIgnoreEnd
        }

        return $plaintext;
    }

    /**
     * @return array{string, string, positive-int}
     *
     * @throws CryptoException
     */
    private static function parametersForKey(
        #[\SensitiveParameter] string $key,
    ): array {
        return match (\strlen($key)) {
            32 => [
                'aes-128-cbc',
                'sha256',
                16,
            ],
            48 => [
                'aes-192-cbc',
                'sha384',
                24,
            ],
            64 => [
                'aes-256-cbc',
                'sha512',
                32,
            ],
            default => throw CryptoException::fromInvalidSymmetricKeyLength(
                algorithm: self::ALGORITHM,
                expectedBytes: '32, 48, or 64',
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

    private static function tag(
        string $hashAlgorithm,
        #[\SensitiveParameter] string $macKey,
        string $nonce,
        string $ciphertext,
        string $additionalData,
        int $tagLength,
    ): string {
        $mac = \hash_hmac(
            algo: $hashAlgorithm,
            data: $additionalData . $nonce . $ciphertext . \pack('J', \strlen($additionalData) * 8),
            key: $macKey,
            binary: true,
        );

        return \substr($mac, 0, $tagLength);
    }
}
