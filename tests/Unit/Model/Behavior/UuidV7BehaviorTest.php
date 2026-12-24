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

namespace Unit\Model\Behavior;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Model\Attribute\Column\Uuid;
use Tuxxedo\Model\Attribute\Column\UuidVersion;
use Tuxxedo\Model\Behavior\UuidV7Behavior;
use Tuxxedo\Model\MetaData\ModelColumn;
use Tuxxedo\Temporal\FixedClock;
use Tuxxedo\Temporal\Instant;

class UuidV7BehaviorTest extends TestCase
{
    public function testAssignsAnIdentifierTimestampedByTheClock(): void
    {
        $model = new class () {
            public ?string $id = null;
        };

        $behavior = new UuidV7Behavior(
            clock: new FixedClock(
                instant: Instant::parse(
                    input: '2026-07-16T10:30:45.123Z',
                ),
            ),
        );

        $behavior->beforeInsert(
            model: $model,
            column: $this->makeColumn(),
        );

        self::assertNotNull($model->id);
        self::assertStringStartsWith('019f6a7a-9083-7', $model->id);
    }

    public function testKeepsAnExistingValue(): void
    {
        $model = new class () {
            public ?string $id = 'existing';
        };

        $behavior = new UuidV7Behavior(
            clock: new FixedClock(
                instant: Instant::parse(
                    input: '2026-07-16T10:30:45.123Z',
                ),
            ),
        );

        $behavior->beforeInsert(
            model: $model,
            column: $this->makeColumn(),
        );

        self::assertSame('existing', $model->id);
    }

    private function makeColumn(): ModelColumn
    {
        return new ModelColumn(
            property: 'id',
            column: 'id',
            nullable: true,
            unique: false,
            readonly: false,
            attribute: new Uuid(
                version: UuidVersion::V7,
            ),
        );
    }
}
