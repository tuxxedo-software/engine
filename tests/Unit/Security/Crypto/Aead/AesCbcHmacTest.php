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

namespace Unit\Security\Crypto\Aead;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Crypto\Aead\AesCbcHmac;
use Tuxxedo\Security\Crypto\CryptoException;

class AesCbcHmacTest extends TestCase
{
    private const string NONCE = '1af38c2dc2b96ffdd86694092341bc04';
    private const string PLAINTEXT = 'A cipher system must not be required to be secret, and it must be able to fall into the hands of the enemy without inconvenience';
    private const string ADDITIONAL_DATA = 'The second principle of Auguste Kerckhoffs';

    private static function bytes(
        string $hex,
    ): string {
        /** @var string */
        return \hex2bin($hex);
    }

    /**
     * @return \Generator<string, array{string, string, string}>
     */
    public static function rfc7518DataProvider(): \Generator
    {
        yield 'RFC 7518 B.1, AES_128_CBC_HMAC_SHA_256' => [
            '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f',
            'c80edfa32ddf39d5ef00c0b468834279a2e46a1b8049f792f76bfe54b903a9c9a94ac9b47ad2655c5f10f9aef71427e2fc6f9b3f399a221489f16362c703233609d45ac69864e3321cf82935ac4096c86e133314c54019e8ca7980dfa4b9cf1b384c486f3a54c51078158ee5d79de59fbd34d848b3d69550a67646344427ade54b8851ffb598f7f80074b9473c82e2db',
            '652c3fa36b0a7c5b3219fab3a30bc1c4',
        ];

        yield 'RFC 7518 B.2, AES_192_CBC_HMAC_SHA_384' => [
            '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f202122232425262728292a2b2c2d2e2f',
            'ea65da6b59e61edb419be62d19712ae5d303eeb50052d0dfd6697f77224c8edb000d279bdc14c1072654bd30944230c657bed4ca0c9f4a8466f22b226d1746214bf8cfc2400add9f5126e479663fc90b3bed787a2f0ffcbf3904be2a641d5c2105bfe591bae23b1d7449e532eef60a9ac8bb6c6b01d35d49787bcd57ef484927f280adc91ac0c4e79c7b11efc60054e3',
            '8490ac0e58949bfe51875d733f93ac2075168039ccc733d7',
        ];

        yield 'RFC 7518 B.3, AES_256_CBC_HMAC_SHA_512' => [
            '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f202122232425262728292a2b2c2d2e2f303132333435363738393a3b3c3d3e3f',
            '4affaaadb78c31c5da4b1b590d10ffbd3dd8d5d302423526912da037ecbcc7bd822c301dd67c373bccb584ad3e9279c2e6d12a1374b77f077553df829410446b36ebd97066296ae6427ea75c2e0846a11a09ccf5370dc80bfecbad28c73f09b3a3b75e662a2594410ae496b2e2e6609e31e6e02cc837f053d21f37ff4f51950bbe2638d09dd7a4930930806d0703b1f6',
            '4dd3b4c088a7f45c216839645b2012bf2e6269a8c56a816dbc1b267761955bc5',
        ];
    }

    #[DataProvider('rfc7518DataProvider')]
    public function testEncryptMatchesRfc7518Vector(
        string $key,
        string $ciphertext,
        string $tag,
    ): void {
        $result = AesCbcHmac::encrypt(
            key: self::bytes($key),
            nonce: self::bytes(self::NONCE),
            plaintext: self::PLAINTEXT,
            additionalData: self::ADDITIONAL_DATA,
        );

        self::assertSame($ciphertext, \bin2hex($result->ciphertext));
        self::assertSame($tag, \bin2hex($result->tag));
    }

    #[DataProvider('rfc7518DataProvider')]
    public function testDecryptReversesRfc7518Vector(
        string $key,
        string $ciphertext,
        string $tag,
    ): void {
        self::assertSame(
            self::PLAINTEXT,
            AesCbcHmac::decrypt(
                key: self::bytes($key),
                nonce: self::bytes(self::NONCE),
                ciphertext: self::bytes($ciphertext),
                tag: self::bytes($tag),
                additionalData: self::ADDITIONAL_DATA,
            ),
        );
    }

    public function testRoundTripWithEmptyPlaintextAndNoAdditionalData(): void
    {
        $key = \random_bytes(32);
        $nonce = \random_bytes(AesCbcHmac::NONCE_LENGTH);

        $result = AesCbcHmac::encrypt(
            key: $key,
            nonce: $nonce,
            plaintext: '',
        );

        self::assertSame(16, \strlen($result->ciphertext));
        self::assertSame(
            '',
            AesCbcHmac::decrypt(
                key: $key,
                nonce: $nonce,
                ciphertext: $result->ciphertext,
                tag: $result->tag,
            ),
        );
    }

    /**
     * @return \Generator<string, array{string, string, string}>
     */
    public static function tamperedDataProvider(): \Generator
    {
        yield 'ciphertext' => [
            'd80edfa32ddf39d5ef00c0b468834279a2e46a1b8049f792f76bfe54b903a9c9a94ac9b47ad2655c5f10f9aef71427e2fc6f9b3f399a221489f16362c703233609d45ac69864e3321cf82935ac4096c86e133314c54019e8ca7980dfa4b9cf1b384c486f3a54c51078158ee5d79de59fbd34d848b3d69550a67646344427ade54b8851ffb598f7f80074b9473c82e2db',
            '652c3fa36b0a7c5b3219fab3a30bc1c4',
            self::ADDITIONAL_DATA,
        ];

        yield 'tag' => [
            'c80edfa32ddf39d5ef00c0b468834279a2e46a1b8049f792f76bfe54b903a9c9a94ac9b47ad2655c5f10f9aef71427e2fc6f9b3f399a221489f16362c703233609d45ac69864e3321cf82935ac4096c86e133314c54019e8ca7980dfa4b9cf1b384c486f3a54c51078158ee5d79de59fbd34d848b3d69550a67646344427ade54b8851ffb598f7f80074b9473c82e2db',
            '652c3fa36b0a7c5b3219fab3a30bc1c5',
            self::ADDITIONAL_DATA,
        ];

        yield 'additional data' => [
            'c80edfa32ddf39d5ef00c0b468834279a2e46a1b8049f792f76bfe54b903a9c9a94ac9b47ad2655c5f10f9aef71427e2fc6f9b3f399a221489f16362c703233609d45ac69864e3321cf82935ac4096c86e133314c54019e8ca7980dfa4b9cf1b384c486f3a54c51078158ee5d79de59fbd34d848b3d69550a67646344427ade54b8851ffb598f7f80074b9473c82e2db',
            '652c3fa36b0a7c5b3219fab3a30bc1c4',
            'The first principle of Auguste Kerckhoffs',
        ];
    }

    #[DataProvider('tamperedDataProvider')]
    public function testDecryptThrowsForTamperedInput(
        string $ciphertext,
        string $tag,
        string $additionalData,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Authenticated decryption with "AES-CBC-HMAC-SHA2" failed');

        AesCbcHmac::decrypt(
            key: self::bytes('000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f'),
            nonce: self::bytes(self::NONCE),
            ciphertext: self::bytes($ciphertext),
            tag: self::bytes($tag),
            additionalData: $additionalData,
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function invalidKeyLengthDataProvider(): \Generator
    {
        yield 'empty' => [
            0,
        ];

        yield '16 bytes' => [
            16,
        ];

        yield '33 bytes' => [
            33,
        ];

        yield '128 bytes' => [
            128,
        ];
    }

    #[DataProvider('invalidKeyLengthDataProvider')]
    public function testEncryptThrowsForInvalidKeyLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-CBC-HMAC-SHA2" requires a symmetric key of 32, 48, or 64 bytes, got ' . $length);

        AesCbcHmac::encrypt(
            key: \str_repeat("\x00", $length),
            nonce: \str_repeat("\x00", AesCbcHmac::NONCE_LENGTH),
            plaintext: 'payload',
        );
    }

    #[DataProvider('invalidKeyLengthDataProvider')]
    public function testDecryptThrowsForInvalidKeyLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-CBC-HMAC-SHA2" requires a symmetric key of 32, 48, or 64 bytes, got ' . $length);

        AesCbcHmac::decrypt(
            key: \str_repeat("\x00", $length),
            nonce: \str_repeat("\x00", AesCbcHmac::NONCE_LENGTH),
            ciphertext: \str_repeat("\x00", 16),
            tag: \str_repeat("\x00", 16),
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function invalidNonceLengthDataProvider(): \Generator
    {
        yield 'empty' => [
            0,
        ];

        yield '1 byte' => [
            1,
        ];

        yield '12 bytes' => [
            12,
        ];

        yield '32 bytes' => [
            32,
        ];
    }

    #[DataProvider('invalidNonceLengthDataProvider')]
    public function testEncryptThrowsForInvalidNonceLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-CBC-HMAC-SHA2" requires a nonce of 16 bytes, got ' . $length);

        AesCbcHmac::encrypt(
            key: \str_repeat("\x00", 32),
            nonce: \str_repeat("\x00", $length),
            plaintext: 'payload',
        );
    }

    #[DataProvider('invalidNonceLengthDataProvider')]
    public function testDecryptThrowsForInvalidNonceLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-CBC-HMAC-SHA2" requires a nonce of 16 bytes, got ' . $length);

        AesCbcHmac::decrypt(
            key: \str_repeat("\x00", 32),
            nonce: \str_repeat("\x00", $length),
            ciphertext: \str_repeat("\x00", 16),
            tag: \str_repeat("\x00", 16),
        );
    }

    /**
     * @return \Generator<string, array{int, int}>
     */
    public static function invalidTagLengthDataProvider(): \Generator
    {
        yield 'empty for a 32-byte key' => [
            32,
            0,
        ];

        yield 'truncated for a 32-byte key' => [
            32,
            15,
        ];

        yield 'full SHA-256 length for a 32-byte key' => [
            32,
            32,
        ];

        yield '16 bytes for a 64-byte key' => [
            64,
            16,
        ];
    }

    #[DataProvider('invalidTagLengthDataProvider')]
    public function testDecryptThrowsForInvalidTagLength(
        int $keyLength,
        int $tagLength,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-CBC-HMAC-SHA2" requires an authentication tag of ' . \intdiv($keyLength, 2) . ' bytes, got ' . $tagLength);

        AesCbcHmac::decrypt(
            key: \str_repeat("\x00", $keyLength),
            nonce: \str_repeat("\x00", AesCbcHmac::NONCE_LENGTH),
            ciphertext: \str_repeat("\x00", 16),
            tag: \str_repeat("\x00", $tagLength),
        );
    }
}
