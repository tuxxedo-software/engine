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

namespace Unit\Temporal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Temporal\DayOfWeek;
use Tuxxedo\Temporal\Instant;

class DayOfWeekTest extends TestCase
{
    /**
     * @return iterable<string, array{string, DayOfWeek}>
     */
    public static function isoDayOfWeekMatrix(): iterable
    {
        yield 'monday' => [
            '2026-01-05T00:00:00Z',
            DayOfWeek::MONDAY,
        ];

        yield 'tuesday' => [
            '2026-01-06T00:00:00Z',
            DayOfWeek::TUESDAY,
        ];

        yield 'wednesday' => [
            '2026-01-07T00:00:00Z',
            DayOfWeek::WEDNESDAY,
        ];

        yield 'thursday' => [
            '2026-01-08T00:00:00Z',
            DayOfWeek::THURSDAY,
        ];

        yield 'friday' => [
            '2026-01-09T00:00:00Z',
            DayOfWeek::FRIDAY,
        ];

        yield 'saturday' => [
            '2026-01-10T00:00:00Z',
            DayOfWeek::SATURDAY,
        ];

        yield 'sunday' => [
            '2026-01-11T00:00:00Z',
            DayOfWeek::SUNDAY,
        ];
    }

    #[DataProvider('isoDayOfWeekMatrix')]
    public function testFromInstantMatchesIsoWeekday(
        string $iso,
        DayOfWeek $expected,
    ): void {
        $instant = Instant::parse(
            input: $iso,
        );

        self::assertSame($expected, DayOfWeek::fromInstant(instant: $instant));
    }

    public function testCasesUseIsoBackingValues(): void
    {
        self::assertSame(1, DayOfWeek::MONDAY->value);
        self::assertSame(7, DayOfWeek::SUNDAY->value);
    }

    /**
     * @return \Generator<string, array{DayOfWeek, int, DayOfWeek}>
     */
    public static function plusDataProvider(): \Generator
    {
        yield 'zero' => [
            DayOfWeek::WEDNESDAY,
            0,
            DayOfWeek::WEDNESDAY,
        ];

        yield 'one day' => [
            DayOfWeek::MONDAY,
            1,
            DayOfWeek::TUESDAY,
        ];

        yield 'across the end of the week' => [
            DayOfWeek::SUNDAY,
            1,
            DayOfWeek::MONDAY,
        ];

        yield 'negative' => [
            DayOfWeek::MONDAY,
            -1,
            DayOfWeek::SUNDAY,
        ];

        yield 'more than a week' => [
            DayOfWeek::FRIDAY,
            15,
            DayOfWeek::SATURDAY,
        ];

        yield 'more than a week backwards' => [
            DayOfWeek::FRIDAY,
            -15,
            DayOfWeek::THURSDAY,
        ];

        yield 'largest int' => [
            DayOfWeek::MONDAY,
            \PHP_INT_MAX,
            DayOfWeek::MONDAY,
        ];

        yield 'smallest int' => [
            DayOfWeek::MONDAY,
            \PHP_INT_MIN,
            DayOfWeek::SUNDAY,
        ];
    }

    #[DataProvider('plusDataProvider')]
    public function testPlusWraps(
        DayOfWeek $start,
        int $days,
        DayOfWeek $expected,
    ): void {
        self::assertSame(
            $expected,
            $start->plus(
                days: $days,
            ),
        );
    }

    /**
     * @return \Generator<string, array{DayOfWeek, int, DayOfWeek}>
     */
    public static function minusDataProvider(): \Generator
    {
        yield 'zero' => [
            DayOfWeek::WEDNESDAY,
            0,
            DayOfWeek::WEDNESDAY,
        ];

        yield 'one day' => [
            DayOfWeek::TUESDAY,
            1,
            DayOfWeek::MONDAY,
        ];

        yield 'across the start of the week' => [
            DayOfWeek::MONDAY,
            1,
            DayOfWeek::SUNDAY,
        ];

        yield 'negative' => [
            DayOfWeek::SUNDAY,
            -1,
            DayOfWeek::MONDAY,
        ];

        yield 'more than three weeks' => [
            DayOfWeek::THURSDAY,
            25,
            DayOfWeek::SUNDAY,
        ];

        yield 'largest int' => [
            DayOfWeek::MONDAY,
            \PHP_INT_MAX,
            DayOfWeek::MONDAY,
        ];

        yield 'smallest int' => [
            DayOfWeek::MONDAY,
            \PHP_INT_MIN,
            DayOfWeek::TUESDAY,
        ];
    }

    #[DataProvider('minusDataProvider')]
    public function testMinusWraps(
        DayOfWeek $start,
        int $days,
        DayOfWeek $expected,
    ): void {
        self::assertSame(
            $expected,
            $start->minus(
                days: $days,
            ),
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function negationDataProvider(): \Generator
    {
        yield 'one' => [
            1,
        ];

        yield 'one cycle' => [
            7,
        ];

        yield 'more than a cycle' => [
            15,
        ];

        yield 'negative' => [
            -20,
        ];

        yield 'largest int' => [
            \PHP_INT_MAX,
        ];
    }

    #[DataProvider('negationDataProvider')]
    public function testPlusOfANegativeEqualsMinus(
        int $days,
    ): void {
        foreach (DayOfWeek::cases() as $case) {
            self::assertSame(
                $case->minus(
                    days: $days,
                ),
                $case->plus(
                    days: -$days,
                ),
            );
        }
    }
}
