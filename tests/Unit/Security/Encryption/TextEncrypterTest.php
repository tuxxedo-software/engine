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

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Crypto\Base64Url;
use Tuxxedo\Security\Crypto\CryptoException;
use Tuxxedo\Security\Encryption\Encrypter;
use Tuxxedo\Security\Encryption\EncryptionException;
use Tuxxedo\Security\Encryption\Key;
use Tuxxedo\Security\Encryption\KeyRing;
use Tuxxedo\Security\Encryption\TextEncrypter;

#[RequiresPhpExtension('sodium')]
class TextEncrypterTest extends TestCase
{
    public function testEncryptReturnsUnpaddedBase64UrlOfTheBinaryPayload(): void
    {
        $encrypter = new Encrypter(
            keyRing: new KeyRing(
                current: 1,
                keys: [
                    new Key(
                        id: 1,
                        material: \random_bytes(Key::LENGTH),
                    ),
                ],
            ),
        );

        $text = (new TextEncrypter(
            encrypter: $encrypter,
        ))->encrypt(
            plaintext: 'secret',
            purpose: 'text',
            context: 'row:1',
        );

        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\z/', $text);
        self::assertSame(
            'secret',
            $encrypter->decrypt(
                payload: Base64Url::decode($text),
                purpose: 'text',
                context: 'row:1',
            ),
        );
    }

    public function testRoundTrip(): void
    {
        $encrypter = new TextEncrypter(
            encrypter: new Encrypter(
                keyRing: new KeyRing(
                    current: 1,
                    keys: [
                        new Key(
                            id: 1,
                            material: \random_bytes(Key::LENGTH),
                        ),
                    ],
                ),
            ),
        );

        self::assertSame(
            'secret',
            $encrypter->decrypt(
                payload: $encrypter->encrypt(
                    plaintext: 'secret',
                    purpose: 'text',
                ),
                purpose: 'text',
            ),
        );
    }

    public function testNeedsReEncryptionAndReEncryptWorkOnText(): void
    {
        $old = new Key(
            id: 1,
            material: \random_bytes(Key::LENGTH),
        );

        $text = (new TextEncrypter(
            encrypter: new Encrypter(
                keyRing: new KeyRing(
                    current: 1,
                    keys: [
                        $old,
                    ],
                ),
            ),
        ))->encrypt(
            plaintext: 'secret',
            purpose: 'text',
        );

        $encrypter = new TextEncrypter(
            encrypter: new Encrypter(
                keyRing: new KeyRing(
                    current: 2,
                    keys: [
                        $old,
                        new Key(
                            id: 2,
                            material: \random_bytes(Key::LENGTH),
                        ),
                    ],
                ),
            ),
        );

        self::assertTrue($encrypter->needsReEncryption($text));

        $reEncrypted = $encrypter->reEncrypt(
            payload: $text,
            purpose: 'text',
        );

        self::assertFalse($encrypter->needsReEncryption($reEncrypted));
        self::assertSame(
            'secret',
            $encrypter->decrypt(
                payload: $reEncrypted,
                purpose: 'text',
            ),
        );
    }

    public function testDecryptThrowsForInvalidText(): void
    {
        $encrypter = new TextEncrypter(
            encrypter: new Encrypter(
                keyRing: new KeyRing(
                    current: 1,
                    keys: [
                        new Key(
                            id: 1,
                            material: \random_bytes(Key::LENGTH),
                        ),
                    ],
                ),
            ),
        );

        try {
            $encrypter->decrypt(
                payload: 'not base64url!',
                purpose: 'text',
            );

            self::fail('Expected EncryptionException for invalid text');
        } catch (EncryptionException $exception) {
            self::assertSame('The encrypted payload is malformed or truncated', $exception->getMessage());
            self::assertInstanceOf(CryptoException::class, $exception->getPrevious());
        }
    }
}
