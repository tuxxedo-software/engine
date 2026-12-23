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

use PHPUnit\Framework\TestCase;
use Tuxxedo\Security\Encryption\EncryptionException;
use Tuxxedo\Security\Encryption\Key;
use Tuxxedo\Security\Encryption\KeyRing;

class KeyRingTest extends TestCase
{
    public function testIndexesKeysByIdAndResolvesTheCurrentKey(): void
    {
        $first = new Key(
            id: 10,
            material: \str_repeat("\x01", Key::LENGTH),
        );

        $second = new Key(
            id: 20,
            material: \str_repeat("\x02", Key::LENGTH),
        );

        $ring = new KeyRing(
            current: 20,
            keys: [
                $first,
                $second,
            ],
        );

        self::assertSame($second, $ring->current);
        self::assertSame($first, $ring->get(10));
        self::assertSame(
            [
                10 => $first,
                20 => $second,
            ],
            $ring->keys,
        );
    }

    public function testGetThrowsForUnknownId(): void
    {
        $ring = new KeyRing(
            current: 1,
            keys: [
                new Key(
                    id: 1,
                    material: \str_repeat("\x01", Key::LENGTH),
                ),
            ],
        );

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encryption key 2 is not in the key ring');

        $ring->get(2);
    }

    public function testThrowsForDuplicateId(): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encryption key id 1 appears more than once in the key ring');

        new KeyRing(
            current: 1,
            keys: [
                new Key(
                    id: 1,
                    material: \str_repeat("\x01", Key::LENGTH),
                ),
                new Key(
                    id: 1,
                    material: \str_repeat("\x02", Key::LENGTH),
                ),
            ],
        );
    }

    public function testThrowsWhenTheCurrentKeyIsNotInTheRing(): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('The current encryption key 2 is not in the key ring');

        new KeyRing(
            current: 2,
            keys: [
                new Key(
                    id: 1,
                    material: \str_repeat("\x01", Key::LENGTH),
                ),
            ],
        );
    }

    public function testThrowsForAnEmptyRing(): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('The current encryption key 1 is not in the key ring');

        new KeyRing(
            current: 1,
            keys: [],
        );
    }
}
