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
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Crypto\Aead\XChaCha20Poly1305;
use Tuxxedo\Security\Crypto\CryptoException;

#[RequiresPhpExtension('sodium')]
class XChaCha20Poly1305Test extends TestCase
{
    private const string KEY = '808182838485868788898a8b8c8d8e8f909192939495969798999a9b9c9d9e9f';
    private const string NONCE = '404142434445464748494a4b4c4d4e4f5051525354555657';
    private const string ADDITIONAL_DATA = '50515253c0c1c2c3c4c5c6c7';
    private const string PLAINTEXT = 'Ladies and Gentlemen of the class of \'99: If I could offer you only one tip for the future, sunscreen would be it.';
    private const string CIPHERTEXT = 'bd6d179d3e83d43b9576579493c0e939572a1700252bfaccbed2902c21396cbb731c7f1b0b4aa6440bf3a82f4eda7e39ae64c6708c54c216cb96b72e1213b4522f8c9ba40db5d945b11b69b982c1bb9e3f3fac2bc369488f76b2383565d3fff921f9664c97637da9768812f615c68b13b52e';
    private const string TAG = 'c0875924c1c7987947deafd8780acf49';

    private static function bytes(
        string $hex,
    ): string {
        /** @var string */
        return \hex2bin($hex);
    }

    public function testEncryptMatchesDraftVector(): void
    {
        $result = XChaCha20Poly1305::encrypt(
            key: self::bytes(self::KEY),
            nonce: self::bytes(self::NONCE),
            plaintext: self::PLAINTEXT,
            additionalData: self::bytes(self::ADDITIONAL_DATA),
        );

        self::assertSame(self::CIPHERTEXT, \bin2hex($result->ciphertext));
        self::assertSame(self::TAG, \bin2hex($result->tag));
    }

    public function testDecryptReversesDraftVector(): void
    {
        self::assertSame(
            self::PLAINTEXT,
            XChaCha20Poly1305::decrypt(
                key: self::bytes(self::KEY),
                nonce: self::bytes(self::NONCE),
                ciphertext: self::bytes(self::CIPHERTEXT),
                tag: self::bytes(self::TAG),
                additionalData: self::bytes(self::ADDITIONAL_DATA),
            ),
        );
    }

    public function testRoundTripWithEmptyPlaintextAndNoAdditionalData(): void
    {
        $key = \random_bytes(XChaCha20Poly1305::KEY_LENGTH);
        $nonce = \random_bytes(XChaCha20Poly1305::NONCE_LENGTH);

        $result = XChaCha20Poly1305::encrypt(
            key: $key,
            nonce: $nonce,
            plaintext: '',
        );

        self::assertSame('', $result->ciphertext);
        self::assertSame(XChaCha20Poly1305::TAG_LENGTH, \strlen($result->tag));
        self::assertSame(
            '',
            XChaCha20Poly1305::decrypt(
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
            'cd6d179d3e83d43b9576579493c0e939572a1700252bfaccbed2902c21396cbb731c7f1b0b4aa6440bf3a82f4eda7e39ae64c6708c54c216cb96b72e1213b4522f8c9ba40db5d945b11b69b982c1bb9e3f3fac2bc369488f76b2383565d3fff921f9664c97637da9768812f615c68b13b52e',
            self::TAG,
            self::ADDITIONAL_DATA,
        ];

        yield 'tag' => [
            self::CIPHERTEXT,
            'c0875924c1c7987947deafd8780acf48',
            self::ADDITIONAL_DATA,
        ];

        yield 'additional data' => [
            self::CIPHERTEXT,
            self::TAG,
            '50515253c0c1c2c3c4c5c6c8',
        ];
    }

    #[DataProvider('tamperedDataProvider')]
    public function testDecryptThrowsForTamperedInput(
        string $ciphertext,
        string $tag,
        string $additionalData,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Authenticated decryption with "XChaCha20-Poly1305" failed');

        XChaCha20Poly1305::decrypt(
            key: self::bytes(self::KEY),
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

        yield '16 bytes' => [
            16,
        ];

        yield '31 bytes' => [
            31,
        ];

        yield '33 bytes' => [
            33,
        ];
    }

    #[DataProvider('invalidKeyLengthDataProvider')]
    public function testEncryptThrowsForInvalidKeyLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "XChaCha20-Poly1305" requires a symmetric key of 32 bytes, got ' . $length);

        XChaCha20Poly1305::encrypt(
            key: \str_repeat("\x00", $length),
            nonce: \str_repeat("\x00", XChaCha20Poly1305::NONCE_LENGTH),
            plaintext: 'payload',
        );
    }

    #[DataProvider('invalidKeyLengthDataProvider')]
    public function testDecryptThrowsForInvalidKeyLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "XChaCha20-Poly1305" requires a symmetric key of 32 bytes, got ' . $length);

        XChaCha20Poly1305::decrypt(
            key: \str_repeat("\x00", $length),
            nonce: \str_repeat("\x00", XChaCha20Poly1305::NONCE_LENGTH),
            ciphertext: 'x',
            tag: \str_repeat("\x00", XChaCha20Poly1305::TAG_LENGTH),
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

        yield '12 bytes' => [
            12,
        ];

        yield '23 bytes' => [
            23,
        ];

        yield '25 bytes' => [
            25,
        ];
    }

    #[DataProvider('invalidNonceLengthDataProvider')]
    public function testEncryptThrowsForInvalidNonceLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "XChaCha20-Poly1305" requires a nonce of 24 bytes, got ' . $length);

        XChaCha20Poly1305::encrypt(
            key: \str_repeat("\x00", XChaCha20Poly1305::KEY_LENGTH),
            nonce: \str_repeat("\x00", $length),
            plaintext: 'payload',
        );
    }

    #[DataProvider('invalidNonceLengthDataProvider')]
    public function testDecryptThrowsForInvalidNonceLength(
        int $length,
    ): void {
        $this->expectException(CryptoException::class);
        $this->expectExceptionMessage('Algorithm "XChaCha20-Poly1305" requires a nonce of 24 bytes, got ' . $length);

        XChaCha20Poly1305::decrypt(
            key: \str_repeat("\x00", XChaCha20Poly1305::KEY_LENGTH),
            nonce: \str_repeat("\x00", $length),
            ciphertext: 'x',
            tag: \str_repeat("\x00", XChaCha20Poly1305::TAG_LENGTH),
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

        yield '15 bytes' => [
            15,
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
        $this->expectExceptionMessage('Algorithm "XChaCha20-Poly1305" requires an authentication tag of 16 bytes, got ' . $length);

        XChaCha20Poly1305::decrypt(
            key: \str_repeat("\x00", XChaCha20Poly1305::KEY_LENGTH),
            nonce: \str_repeat("\x00", XChaCha20Poly1305::NONCE_LENGTH),
            ciphertext: 'x',
            tag: \str_repeat("\x00", $length),
        );
    }
}
