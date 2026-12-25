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
use Tuxxedo\Model\Attribute\Column\DateTimeFormat;
use Tuxxedo\Model\Hydrator\Coercer\LocalDateTimeCoercer;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalDateTime;

class LocalDateTimeCoercerTest extends TestCase
{
    public function testHydrateWithTheDefaultFormat(): void
    {
        $result = (new LocalDateTimeCoercer())->hydrate(value: '2026-10-25 02:30:15');

        self::assertSame('2026-10-25T02:30:15', $result->toIso8601());
    }

    public function testHydrateKeepsMicroseconds(): void
    {
        $result = (new LocalDateTimeCoercer(format: 'Y-m-d H:i:s.u'))->hydrate(value: '2026-10-25 02:30:15.123456');

        self::assertSame('2026-10-25T02:30:15.123456000', $result->toIso8601());
    }

    public function testHydrateWithAnIso8601FormatEnum(): void
    {
        $result = (new LocalDateTimeCoercer(format: DateTimeFormat::ISO_8601))->hydrate(value: '2026-10-25T02:30:15+02:00');

        self::assertSame('2026-10-25T02:30:15', $result->toIso8601());
    }

    public function testDehydrateProducesTheFormattedWallClock(): void
    {
        self::assertSame(
            '2026-10-25 02:30:15',
            (new LocalDateTimeCoercer())->dehydrate(
                value: LocalDateTime::of(year: 2026, month: 10, day: 25, hour: 2, minute: 30, second: 15),
            ),
        );
    }

    public function testHydrateRejectsNonStrings(): void
    {
        $this->expectException(ModelException::class);

        (new LocalDateTimeCoercer())->hydrate(value: 42);
    }

    public function testHydrateRejectsValuesNotMatchingTheFormat(): void
    {
        $this->expectException(ModelException::class);

        (new LocalDateTimeCoercer())->hydrate(value: '25/10/2026');
    }

    public function testDehydrateRejectsOtherValues(): void
    {
        $this->expectException(ModelException::class);

        (new LocalDateTimeCoercer())->dehydrate(
            value: LocalDate::of(year: 2026, month: 10, day: 25),
        );
    }
}
