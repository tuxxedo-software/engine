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
use Tuxxedo\Model\Hydrator\Coercer\BinaryUlidCoercer;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Uuid\UuidException;

class BinaryUlidCoercerTest extends TestCase
{
    public function testHydrateTurnsBytesIntoTheCanonicalString(): void
    {
        self::assertSame(
            '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            (new BinaryUlidCoercer())->hydrate(
                value: \pack('H*', '01563e3ab5d3d6764c61efb99302bd5b'),
            ),
        );
    }

    public function testHydrateRejectsWrongByteLength(): void
    {
        $this->expectException(ModelException::class);

        (new BinaryUlidCoercer())->hydrate(
            value: 'short',
        );
    }

    public function testHydrateRejectsNonStringValues(): void
    {
        $this->expectException(ModelException::class);

        (new BinaryUlidCoercer())->hydrate(
            value: 16,
        );
    }

    public function testDehydrateTurnsTheCanonicalStringIntoBinary(): void
    {
        self::assertSame(
            \pack('H*', '01563e3ab5d3d6764c61efb99302bd5b'),
            (new BinaryUlidCoercer())->dehydrate(
                value: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
            )->bytes,
        );
    }

    public function testDehydrateRejectsNonStringValues(): void
    {
        $this->expectException(ModelException::class);

        (new BinaryUlidCoercer())->dehydrate(
            value: 16,
        );
    }

    public function testDehydrateRejectsInvalidIdentifiers(): void
    {
        $this->expectException(UuidException::class);

        (new BinaryUlidCoercer())->dehydrate(
            value: 'not-a-ulid',
        );
    }
}
