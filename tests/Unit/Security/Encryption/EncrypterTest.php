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

namespace Unit\Security\Encryption;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Crypto\Aead\AesGcm;
use Tuxxedo\Security\Crypto\Aead\XChaCha20Poly1305;
use Tuxxedo\Security\Crypto\Base64Url;
use Tuxxedo\Security\Encryption\Config\EncryptionConfig;
use Tuxxedo\Security\Encryption\Config\EncryptionKeyConfig;
use Tuxxedo\Security\Encryption\Encrypter;
use Tuxxedo\Security\Encryption\EncryptionAlgorithm;
use Tuxxedo\Security\Encryption\EncryptionException;
use Tuxxedo\Security\Encryption\Key;
use Tuxxedo\Security\Encryption\KeyRing;

#[RequiresPhpExtension('sodium')]
class EncrypterTest extends TestCase
{
    private static function encrypter(
        int $current,
        Key ...$keys,
    ): Encrypter {
        return new Encrypter(
            keyRing: new KeyRing(
                current: $current,
                keys: \array_values($keys),
            ),
        );
    }

    public function testRoundTripWithXChaCha20Poly1305(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'sk_live_secret',
            purpose: 'integration-credentials',
            context: 'tenant:42:stripe',
        );

        self::assertSame(
            'sk_live_secret',
            $encrypter->decrypt(
                payload: $payload,
                purpose: 'integration-credentials',
                context: 'tenant:42:stripe',
            ),
        );
    }

    public function testRoundTripWithAes256Gcm(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
                algorithm: EncryptionAlgorithm::AES_256_GCM,
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'totp-secret',
            purpose: 'totp',
        );

        self::assertSame(
            Encrypter::HEADER_LENGTH + AesGcm::NONCE_LENGTH + \strlen('totp-secret') + Encrypter::TAG_LENGTH,
            \strlen($payload),
        );

        self::assertSame(
            'totp-secret',
            $encrypter->decrypt(
                payload: $payload,
                purpose: 'totp',
            ),
        );
    }

    public function testRoundTripWithEmptyPlaintext(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        self::assertSame(
            '',
            $encrypter->decrypt(
                payload: $encrypter->encrypt(
                    plaintext: '',
                    purpose: 'empty',
                ),
                purpose: 'empty',
            ),
        );
    }

    public function testPayloadFollowsTheEnvelopeLayout(): void
    {
        $encrypter = self::encrypter(
            7,
            new Key(
                id: 7,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'layout',
        );

        self::assertSame(
            "\x01\x01\x00\x00\x00\x07",
            \substr($payload, 0, Encrypter::HEADER_LENGTH),
        );

        self::assertSame(
            Encrypter::HEADER_LENGTH + XChaCha20Poly1305::NONCE_LENGTH + \strlen('secret') + Encrypter::TAG_LENGTH,
            \strlen($payload),
        );
    }

    public function testPayloadIsSealedWithTheDerivedKeyAndAdditionalData(): void
    {
        $material = \random_bytes(Key::LENGTH);
        $encrypter = self::encrypter(
            258,
            new Key(
                id: 258,
                material: $material,
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'integration-credentials',
            context: 'tenant:42',
        );

        $header = \substr($payload, 0, Encrypter::HEADER_LENGTH);
        $derivedKey = \hash_hkdf(
            algo: 'sha256',
            key: $material,
            length: Key::LENGTH,
            info: "\x01" . 'integration-credentials',
        );

        self::assertSame("\x01\x01\x00\x00\x01\x02", $header);
        self::assertSame(
            'secret',
            XChaCha20Poly1305::decrypt(
                key: $derivedKey,
                nonce: \substr($payload, Encrypter::HEADER_LENGTH, XChaCha20Poly1305::NONCE_LENGTH),
                ciphertext: \substr($payload, Encrypter::HEADER_LENGTH + XChaCha20Poly1305::NONCE_LENGTH, -Encrypter::TAG_LENGTH),
                tag: \substr($payload, -Encrypter::TAG_LENGTH),
                additionalData: $header . \pack('N', 23) . 'integration-credentials' . \pack('N', 9) . 'tenant:42',
            ),
        );
    }

    public function testEncryptUsesAFreshNonceEachTime(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        self::assertNotSame(
            $encrypter->encrypt(
                plaintext: 'secret',
                purpose: 'nonce',
            ),
            $encrypter->encrypt(
                plaintext: 'secret',
                purpose: 'nonce',
            ),
        );
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function mismatchedBindingDataProvider(): \Generator
    {
        yield 'other purpose' => [
            'other-purpose',
            'tenant:42',
        ];

        yield 'other context' => [
            'integration-credentials',
            'tenant:43',
        ];

        yield 'missing context' => [
            'integration-credentials',
            '',
        ];
    }

    #[DataProvider('mismatchedBindingDataProvider')]
    public function testDecryptThrowsForMismatchedPurposeOrContext(
        string $purpose,
        string $context,
    ): void {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'integration-credentials',
            context: 'tenant:42',
        );

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Decryption failed');

        $encrypter->decrypt(
            payload: $payload,
            purpose: $purpose,
            context: $context,
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function tamperedOffsetDataProvider(): \Generator
    {
        yield 'nonce' => [
            Encrypter::HEADER_LENGTH,
        ];

        yield 'ciphertext' => [
            Encrypter::HEADER_LENGTH + XChaCha20Poly1305::NONCE_LENGTH,
        ];

        yield 'tag' => [
            -1,
        ];
    }

    #[DataProvider('tamperedOffsetDataProvider')]
    public function testDecryptThrowsForTamperedPayload(
        int $offset,
    ): void {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'tamper',
        );

        $payload[$offset] = \chr(\ord($payload[$offset]) ^ 0x01);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Decryption failed');

        $encrypter->decrypt(
            payload: $payload,
            purpose: 'tamper',
        );
    }

    public function testDecryptThrowsForUnknownKeyId(): void
    {
        $payload = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        )->encrypt(
            plaintext: 'secret',
            purpose: 'rotation',
        );

        $encrypter = self::encrypter(
            2,
            new Key(
                id: 2,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encryption key 1 is not in the key ring');

        $encrypter->decrypt(
            payload: $payload,
            purpose: 'rotation',
        );
    }

    public function testRotationKeepsOldPayloadsReadableAndReEncryptsOntoTheCurrentKey(): void
    {
        $old = new Key(
            id: 1,
            material: \random_bytes(Key::LENGTH),
            algorithm: EncryptionAlgorithm::AES_256_GCM,
        );

        $payload = self::encrypter(
            1,
            $old,
        )->encrypt(
            plaintext: 'secret',
            purpose: 'rotation',
            context: 'row:5',
        );

        $encrypter = self::encrypter(
            2,
            $old,
            new Key(
                id: 2,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        self::assertTrue($encrypter->needsReEncryption($payload));
        self::assertSame(
            'secret',
            $encrypter->decrypt(
                payload: $payload,
                purpose: 'rotation',
                context: 'row:5',
            ),
        );

        $reEncrypted = $encrypter->reEncrypt(
            payload: $payload,
            purpose: 'rotation',
            context: 'row:5',
        );

        self::assertFalse($encrypter->needsReEncryption($reEncrypted));
        self::assertSame("\x01\x01\x00\x00\x00\x02", \substr($reEncrypted, 0, Encrypter::HEADER_LENGTH));
        self::assertSame(
            'secret',
            $encrypter->decrypt(
                payload: $reEncrypted,
                purpose: 'rotation',
                context: 'row:5',
            ),
        );
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function malformedPayloadDataProvider(): \Generator
    {
        yield 'empty' => [
            '',
        ];

        yield 'shorter than the header' => [
            "\x01\x01\x00\x00\x00",
        ];

        yield 'header only' => [
            "\x01\x01\x00\x00\x00\x01",
        ];

        yield 'missing tag' => [
            "\x01\x01\x00\x00\x00\x01" . \str_repeat("\x00", XChaCha20Poly1305::NONCE_LENGTH + Encrypter::TAG_LENGTH - 1),
        ];
    }

    #[DataProvider('malformedPayloadDataProvider')]
    public function testDecryptThrowsForMalformedPayload(
        string $payload,
    ): void {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('The encrypted payload is malformed or truncated');

        $encrypter->decrypt(
            payload: $payload,
            purpose: 'malformed',
        );
    }

    public function testDecryptThrowsForUnsupportedVersion(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'version',
        );

        $payload[0] = "\x02";

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted payload version 2 is not supported');

        $encrypter->decrypt(
            payload: $payload,
            purpose: 'version',
        );
    }

    public function testDecryptThrowsForUnknownAlgorithm(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'algorithm',
        );

        $payload[1] = "\x09";

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted payload uses unknown algorithm id 9');

        $encrypter->decrypt(
            payload: $payload,
            purpose: 'algorithm',
        );
    }

    public function testDecryptThrowsWhenThePayloadAlgorithmDoesNotMatchTheKey(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'algorithm',
        );

        $payload[1] = \chr(EncryptionAlgorithm::AES_256_GCM->value);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted payload names a different algorithm than encryption key 1');

        $encrypter->decrypt(
            payload: $payload,
            purpose: 'algorithm',
        );
    }

    public function testEncryptThrowsForEmptyPurpose(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('An encryption purpose must not be empty');

        $encrypter->encrypt(
            plaintext: 'secret',
            purpose: '',
        );
    }

    public function testDecryptThrowsForEmptyPurpose(): void
    {
        $encrypter = self::encrypter(
            1,
            new Key(
                id: 1,
                material: \random_bytes(Key::LENGTH),
            ),
        );

        $payload = $encrypter->encrypt(
            plaintext: 'secret',
            purpose: 'purpose',
        );

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('An encryption purpose must not be empty');

        $encrypter->decrypt(
            payload: $payload,
            purpose: '',
        );
    }

    public function testCreateFromConfigBuildsTheKeyRing(): void
    {
        $encrypter = Encrypter::createFromConfig(
            new EncryptionConfig(
                current: 2,
                keys: [
                    new EncryptionKeyConfig(
                        id: 1,
                        key: Base64Url::encode(\random_bytes(Key::LENGTH)),
                        algorithm: EncryptionAlgorithm::AES_256_GCM,
                    ),
                    new EncryptionKeyConfig(
                        id: 2,
                        key: Base64Url::encode(\random_bytes(Key::LENGTH)),
                    ),
                ],
            ),
        );

        self::assertSame(2, $encrypter->keyRing->current->id);
        self::assertSame(EncryptionAlgorithm::XCHACHA20_POLY1305, $encrypter->keyRing->current->algorithm);
        self::assertSame(EncryptionAlgorithm::AES_256_GCM, $encrypter->keyRing->get(1)->algorithm);
        self::assertSame(
            'secret',
            $encrypter->decrypt(
                payload: $encrypter->encrypt(
                    plaintext: 'secret',
                    purpose: 'config',
                ),
                purpose: 'config',
            ),
        );
    }

    public function testCreateFromConfigThrowsForInvalidKeyEncodingWithoutRevealingTheKey(): void
    {
        try {
            Encrypter::createFromConfig(
                new EncryptionConfig(
                    current: 1,
                    keys: [
                        new EncryptionKeyConfig(
                            id: 1,
                            key: 'not+base64url/secret==',
                        ),
                    ],
                ),
            );

            self::fail('Expected EncryptionException for an invalid key encoding');
        } catch (EncryptionException $exception) {
            self::assertSame('Encryption key 1 is not valid base64url encoded data', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public function testCreateFromConfigThrowsForWrongKeyLength(): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encryption key 1 must be 32 bytes, got 16');

        Encrypter::createFromConfig(
            new EncryptionConfig(
                current: 1,
                keys: [
                    new EncryptionKeyConfig(
                        id: 1,
                        key: Base64Url::encode(\random_bytes(16)),
                    ),
                ],
            ),
        );
    }
}
