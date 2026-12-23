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
use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Encryption\EncryptionAlgorithm;
use Tuxxedo\Security\Encryption\EncryptionException;
use Tuxxedo\Security\Encryption\Key;

class KeyTest extends TestCase
{
    public function testDefaultsToXChaCha20Poly1305(): void
    {
        $key = new Key(
            id: 1,
            material: \str_repeat("\x00", Key::LENGTH),
        );

        self::assertSame(EncryptionAlgorithm::XCHACHA20_POLY1305, $key->algorithm);
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function validIdDataProvider(): \Generator
    {
        yield 'zero' => [
            0,
        ];

        yield 'largest unsigned 32-bit value' => [
            Key::MAX_ID,
        ];
    }

    #[DataProvider('validIdDataProvider')]
    public function testAcceptsIdsAtTheEdgesOfTheRange(
        int $id,
    ): void {
        $key = new Key(
            id: $id,
            material: \str_repeat("\x00", Key::LENGTH),
        );

        self::assertSame($id, $key->id);
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function invalidIdDataProvider(): \Generator
    {
        yield 'negative' => [
            -1,
        ];

        yield 'above the unsigned 32-bit range' => [
            Key::MAX_ID + 1,
        ];
    }

    #[DataProvider('invalidIdDataProvider')]
    public function testThrowsForIdOutsideTheRange(
        int $id,
    ): void {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encryption key id ' . $id . ' is outside the unsigned 32-bit range');

        new Key(
            id: $id,
            material: \str_repeat("\x00", Key::LENGTH),
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function invalidLengthDataProvider(): \Generator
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

    #[DataProvider('invalidLengthDataProvider')]
    public function testThrowsForMaterialThatIsNotThirtyTwoBytes(
        int $length,
    ): void {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encryption key 3 must be 32 bytes, got ' . $length);

        new Key(
            id: 3,
            material: \str_repeat("\x00", $length),
        );
    }
}
