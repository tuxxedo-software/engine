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

namespace Unit\Model\Hydrator\Coercer;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Model\Hydrator\Coercer\BinaryUuidCoercer;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Uuid\UuidException;

class BinaryUuidCoercerTest extends TestCase
{
    public function testHydrateTurnsBytesIntoTheCanonicalString(): void
    {
        self::assertSame(
            '00112233-4455-6677-8899-aabbccddeeff',
            (new BinaryUuidCoercer())->hydrate(
                value: \pack('H*', '00112233445566778899aabbccddeeff'),
            ),
        );
    }

    public function testHydrateRejectsWrongByteLength(): void
    {
        $this->expectException(ModelException::class);

        (new BinaryUuidCoercer())->hydrate(
            value: 'short',
        );
    }

    public function testHydrateRejectsNonStringValues(): void
    {
        $this->expectException(ModelException::class);

        (new BinaryUuidCoercer())->hydrate(
            value: 16,
        );
    }

    public function testDehydrateTurnsTheCanonicalStringIntoBinary(): void
    {
        self::assertSame(
            \pack('H*', '00112233445566778899aabbccddeeff'),
            (new BinaryUuidCoercer())->dehydrate(
                value: '00112233-4455-6677-8899-aabbccddeeff',
            )->bytes,
        );
    }

    public function testDehydrateRejectsNonStringValues(): void
    {
        $this->expectException(ModelException::class);

        (new BinaryUuidCoercer())->dehydrate(
            value: 16,
        );
    }

    public function testDehydrateRejectsInvalidIdentifiers(): void
    {
        $this->expectException(UuidException::class);

        (new BinaryUuidCoercer())->dehydrate(
            value: 'not-a-uuid',
        );
    }
}
