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
use Tuxxedo\Security\Crypto\Aead\AesGcm;
use Tuxxedo\Security\Crypto\CryptoException;

class AesGcmTest extends TestCase
{
    private const string NONCE = 'cafebabefacedbaddecaf888';
    private const string PLAINTEXT = 'd9313225f88406e5a55909c5aff5269a86a7a9531534f7da2e4c303d8a318a721c3c0c95956809532fcf0e2449a6b525b16aedf5aa0de657ba637b39';
    private const string ADDITIONAL_DATA = 'feedfacedeadbeeffeedfacedeadbeefabaddad2';

    private static function bytes(
        string $hex,
    ): string {
        /** @var string */
        return \hex2bin($hex);
    }

    /**
     * @return \Generator<string, array{string, string, string}>
     */
    public static function knownAnswerDataProvider(): \Generator
    {
        yield 'GCM test case 4, 128-bit key' => [
            'feffe9928665731c6d6a8f9467308308',
            '42831ec2217774244b7221b784d0d49ce3aa212f2c02a4e035c17e2329aca12e21d514b25466931c7d8f6a5aac84aa051ba30b396a0aac973d58e091',
            '5bc94fbc3221a5db94fae95ae7121a47',
        ];

        yield 'GCM test case 10, 192-bit key' => [
            'feffe9928665731c6d6a8f9467308308feffe9928665731c',
            '3980ca0b3c00e841eb06fac4872a2757859e1ceaa6efd984628593b40ca1e19c7d773d00c144c525ac619d18c84a3f4718e2448b2fe324d9ccda2710',
            '2519498e80f1478f37ba55bd6d27618c',
        ];

        yield 'GCM test case 16, 256-bit key' => [
            'feffe9928665731c6d6a8f9467308308feffe9928665731c6d6a8f9467308308',
            '522dc1f099567d07f47f37a32a84427d643a8cdcbfe5c0c97598a2bd2555d1aa8cb08e48590dbb3da7b08b1056828838c5f61e6393ba7a0abcc9f662',
            '76fc6ece0f4e1768cddf8853bb2d551b',
        ];
    }

    #[DataProvider('knownAnswerDataProvider')]
    public function testEncryptMatchesKnownAnswer(
        string $key,
        string $ciphertext,
        string $tag,
    ): void {
        $result = AesGcm::encrypt(
            key: self::bytes($key),
            nonce: self::bytes(self::NONCE),
            plaintext: self::bytes(self::PLAINTEXT),
            additionalData: self::bytes(self::ADDITIONAL_DATA),
        );

        self::assertSame($ciphertext, \bin2hex($result->ciphertext));
        self::assertSame($tag, \bin2hex($result->tag));
    }

    #[DataProvider('knownAnswerDataProvider')]
    public function testDecryptReversesKnownAnswer(
        string $key,
        string $ciphertext,
        string $tag,
    ): void {
        self::assertSame(
            self::PLAINTEXT,
            \bin2hex(
                AesGcm::decrypt(
                    key: self::bytes($key),
                    nonce: self::bytes(self::NONCE),
                    ciphertext: self::bytes($ciphertext),
                    tag: self::bytes($tag),
                    additionalData: self::bytes(self::ADDITIONAL_DATA),
                ),
            ),
        );
    }

    public function testRoundTripWithEmptyPlaintextAndNoAdditionalData(): void
    {
        $key = \random_bytes(32);
        $nonce = \random_bytes(AesGcm::NONCE_LENGTH);

        $result = AesGcm::encrypt(
            key: $key,
            nonce: $nonce,
            plaintext: '',
        );

        self::assertSame('', $result->ciphertext);
        self::assertSame(AesGcm::TAG_LENGTH, \strlen($result->tag));
        self::assertSame(
            '',
            AesGcm::decrypt(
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
            '42831ec2217774244b7221b784d0d49ce3aa212f2c02a4e035c17e2329aca12e21d514b25466931c7d8f6a5aac84aa051ba30b396a0aac973d58e090',
            '5bc94fbc3221a5db94fae95ae7121a47',
            self::ADDITIONAL_DATA,
        ];

        yield 'tag' => [
            '42831ec2217774244b7221b784d0d49ce3aa212f2c02a4e035c17e2329aca12e21d514b25466931c7d8f6a5aac84aa051ba30b396a0aac973d58e091',
            '5bc94fbc3221a5db94fae95ae7121a46',
            self::ADDITIONAL_DATA,
        ];

        yield 'additional data' => [
            '42831ec2217774244b7221b784d0d49ce3aa212f2c02a4e035c17e2329aca12e21d514b25466931c7d8f6a5aac84aa051ba30b396a0aac973d58e091',
            '5bc94fbc3221a5db94fae95ae7121a47',
            'feedfacedeadbeeffeedfacedeadbeefabaddad3',
        ];
    }

    #[DataProvider('tamperedDataProvider')]
    public function testDecryptThrowsForTamperedInput(
        string $ciphertext,
        string $tag,
        string $additionalData,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Authenticated decryption with "AES-GCM" failed');

        AesGcm::decrypt(
            key: self::bytes('feffe9928665731c6d6a8f9467308308'),
            nonce: self::bytes(self::NONCE),
            ciphertext: self::bytes($ciphertext),
            tag: self::bytes($tag),
            additionalData: self::bytes($additionalData),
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

        yield '15 bytes' => [
            15,
        ];

        yield '20 bytes' => [
            20,
        ];

        yield '64 bytes' => [
            64,
        ];
    }

    #[DataProvider('invalidKeyLengthDataProvider')]
    public function testEncryptThrowsForInvalidKeyLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-GCM" requires a symmetric key of 16, 24, or 32 bytes, got ' . $length);

        AesGcm::encrypt(
            key: \str_repeat("\x00", $length),
            nonce: \str_repeat("\x00", AesGcm::NONCE_LENGTH),
            plaintext: 'payload',
        );
    }

    #[DataProvider('invalidKeyLengthDataProvider')]
    public function testDecryptThrowsForInvalidKeyLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-GCM" requires a symmetric key of 16, 24, or 32 bytes, got ' . $length);

        AesGcm::decrypt(
            key: \str_repeat("\x00", $length),
            nonce: \str_repeat("\x00", AesGcm::NONCE_LENGTH),
            ciphertext: 'x',
            tag: \str_repeat("\x00", AesGcm::TAG_LENGTH),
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

        yield '16 bytes' => [
            16,
        ];

        yield '24 bytes' => [
            24,
        ];
    }

    #[DataProvider('invalidNonceLengthDataProvider')]
    public function testEncryptThrowsForInvalidNonceLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-GCM" requires a nonce of 12 bytes, got ' . $length);

        AesGcm::encrypt(
            key: \str_repeat("\x00", 16),
            nonce: \str_repeat("\x00", $length),
            plaintext: 'payload',
        );
    }

    #[DataProvider('invalidNonceLengthDataProvider')]
    public function testDecryptThrowsForInvalidNonceLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-GCM" requires a nonce of 12 bytes, got ' . $length);

        AesGcm::decrypt(
            key: \str_repeat("\x00", 16),
            nonce: \str_repeat("\x00", $length),
            ciphertext: 'x',
            tag: \str_repeat("\x00", AesGcm::TAG_LENGTH),
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function invalidTagLengthDataProvider(): \Generator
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

        yield '17 bytes' => [
            17,
        ];
    }

    #[DataProvider('invalidTagLengthDataProvider')]
    public function testDecryptThrowsForInvalidTagLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "AES-GCM" requires an authentication tag of 16 bytes, got ' . $length);

        AesGcm::decrypt(
            key: \str_repeat("\x00", 16),
            nonce: \str_repeat("\x00", AesGcm::NONCE_LENGTH),
            ciphertext: 'x',
            tag: \str_repeat("\x00", $length),
        );
    }
}
