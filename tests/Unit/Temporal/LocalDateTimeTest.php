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
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalDateTime;
use Tuxxedo\Temporal\LocalTime;
use Tuxxedo\Temporal\TemporalException;
use Tuxxedo\Temporal\TimeDisambiguation;
use Tuxxedo\Temporal\TimePrecision;
use Tuxxedo\Temporal\TimeZone;

class LocalDateTimeTest extends TestCase
{
    public function testOfBuildsFromComponents(): void
    {
        $dateTime = LocalDateTime::of(
            year: 2026,
            month: 7,
            day: 16,
            hour: 9,
            minute: 30,
            second: 15,
            nanosecond: 123_456_789,
        );

        self::assertTrue($dateTime->date->equals(LocalDate::of(year: 2026, month: 7, day: 16)));
        self::assertTrue($dateTime->time->equals(LocalTime::of(hour: 9, minute: 30, second: 15, nanosecond: 123_456_789)));
        self::assertSame('2026-07-16T09:30:15.123456789', $dateTime->toIso8601());
    }

    public function testOfRejectsInvalidComponents(): void
    {
        $this->expectException(TemporalException::class);

        LocalDateTime::of(
            year: 2026,
            month: 2,
            day: 30,
        );
    }

    public function testFromDateAndTimeCombinesBoth(): void
    {
        $dateTime = LocalDateTime::fromDateAndTime(
            date: LocalDate::of(year: 2026, month: 7, day: 16),
            time: LocalTime::noon(),
        );

        self::assertSame('2026-07-16T12:00:00', $dateTime->toIso8601());
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function parseDataProvider(): \Generator
    {
        yield 'with seconds' => [
            '2026-07-16T09:30:15',
            '2026-07-16T09:30:15',
        ];

        yield 'seconds are optional' => [
            '2026-07-16T09:30',
            '2026-07-16T09:30:00',
        ];

        yield 'fraction' => [
            '2026-07-16T09:30:15.5',
            '2026-07-16T09:30:15.500000000',
        ];

        yield 'space and lowercase separator' => [
            '2026-07-16 09:30:15',
            '2026-07-16T09:30:15',
        ];

        yield 'lowercase separator' => [
            '2026-07-16t09:30:15',
            '2026-07-16T09:30:15',
        ];
    }

    #[DataProvider('parseDataProvider')]
    public function testParseAcceptsLocalForms(
        string $input,
        string $expected,
    ): void {
        self::assertSame($expected, LocalDateTime::parse($input)->toIso8601());
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function malformedDataProvider(): \Generator
    {
        yield 'zulu' => [
            '2026-07-16T09:30:15Z',
        ];

        yield 'offset' => [
            '2026-07-16T09:30:15+02:00',
        ];

        yield 'zone' => [
            '2026-07-16T09:30:15[Europe/Copenhagen]',
        ];

        yield 'date only' => [
            '2026-07-16',
        ];

        yield 'relative' => [
            'tomorrow',
        ];

        yield 'fraction without seconds' => [
            '2026-07-16T09:30.5',
        ];
    }

    #[DataProvider('malformedDataProvider')]
    public function testParseRejectsNonLocalInput(
        string $input,
    ): void {
        $this->expectException(TemporalException::class);
        $this->expectExceptionMessage('as a LocalDateTime');

        LocalDateTime::parse($input);
    }

    public function testParseRejectsOutOfRangeComponents(): void
    {
        $this->expectException(TemporalException::class);

        LocalDateTime::parse('2026-07-16T24:00:00');
    }

    public function testFromInstantTakesTheWallClockInTheZone(): void
    {
        $dateTime = LocalDateTime::fromInstant(
            instant: Instant::parse('2026-07-16T10:00:00.000000005Z'),
            timeZone: TimeZone::parse('Europe/Copenhagen'),
        );

        self::assertSame('2026-07-16T12:00:00.000000005', $dateTime->toIso8601());
    }

    public function testComparisons(): void
    {
        $morning = LocalDateTime::of(year: 2026, month: 7, day: 16, hour: 9);
        $evening = LocalDateTime::of(year: 2026, month: 7, day: 16, hour: 21);
        $tomorrow = LocalDateTime::of(year: 2026, month: 7, day: 17);

        self::assertTrue($morning->equals(LocalDateTime::of(year: 2026, month: 7, day: 16, hour: 9)));
        self::assertFalse($morning->equals($evening));
        self::assertTrue($morning->isBefore($evening));
        self::assertTrue($evening->isBefore($tomorrow));
        self::assertFalse($tomorrow->isBefore($evening));
        self::assertTrue($evening->isAfter($morning));
        self::assertTrue($tomorrow->isAfter($evening));
        self::assertFalse($morning->isAfter($evening));
    }

    public function testFormatUsesTheWallClock(): void
    {
        self::assertSame(
            '16/07/2026 09:30:15.123456',
            LocalDateTime::of(year: 2026, month: 7, day: 16, hour: 9, minute: 30, second: 15, nanosecond: 123_456_789)->format('d/m/Y H:i:s.u'),
        );
    }

    public function testCalendarArithmeticKeepsTheTime(): void
    {
        $dateTime = LocalDateTime::of(year: 2026, month: 1, day: 31, hour: 9, minute: 30);

        self::assertSame('2026-02-01T09:30:00', $dateTime->plusDays(1)->toIso8601());
        self::assertSame('2026-01-30T09:30:00', $dateTime->minusDays(1)->toIso8601());
        self::assertSame('2026-03-31T09:30:00', $dateTime->plusMonths(2)->toIso8601());
        self::assertSame('2025-12-31T09:30:00', $dateTime->minusMonths(1)->toIso8601());
        self::assertSame('2027-01-31T09:30:00', $dateTime->plusYears(1)->toIso8601());
        self::assertSame('2025-01-31T09:30:00', $dateTime->minusYears(1)->toIso8601());
    }

    public function testAtZoneResolvesAnOrdinaryTime(): void
    {
        $instant = LocalDateTime::of(year: 2026, month: 7, day: 16, hour: 12, nanosecond: 123_456_789)->atZone(
            timeZone: TimeZone::parse('Europe/Copenhagen'),
            disambiguation: TimeDisambiguation::REJECT,
        );

        self::assertSame('2026-07-16T12:00:00.123456789+02:00', $instant->toIso8601(TimePrecision::NANOSECONDS));
        self::assertSame('Europe/Copenhagen', $instant->toDateTime()->getTimezone()->getName());
    }

    public function testAtZoneWithAFixedOffsetZone(): void
    {
        $instant = LocalDateTime::of(year: 2026, month: 7, day: 16, hour: 12)->atZone(
            timeZone: TimeZone::parse('+05:30'),
        );

        self::assertTrue($instant->equals(Instant::parse('2026-07-16T06:30:00Z')));
    }

    /**
     * @return \Generator<string, array{TimeDisambiguation, string}>
     */
    public static function overlapDataProvider(): \Generator
    {
        yield 'compatible takes the earlier' => [
            TimeDisambiguation::COMPATIBLE,
            '2026-10-25T00:30:00Z',
        ];

        yield 'earlier' => [
            TimeDisambiguation::EARLIER,
            '2026-10-25T00:30:00Z',
        ];

        yield 'later' => [
            TimeDisambiguation::LATER,
            '2026-10-25T01:30:00Z',
        ];
    }

    #[DataProvider('overlapDataProvider')]
    public function testAtZoneInADaylightSavingOverlap(
        TimeDisambiguation $disambiguation,
        string $expected,
    ): void {
        $instant = LocalDateTime::of(year: 2026, month: 10, day: 25, hour: 2, minute: 30)->atZone(
            timeZone: TimeZone::parse('Europe/Copenhagen'),
            disambiguation: $disambiguation,
        );

        self::assertTrue($instant->equals(Instant::parse($expected)));
    }

    /**
     * @return \Generator<string, array{TimeDisambiguation, string}>
     */
    public static function gapDataProvider(): \Generator
    {
        yield 'compatible moves forward' => [
            TimeDisambiguation::COMPATIBLE,
            '2026-03-29T01:30:00Z',
        ];

        yield 'earlier moves back' => [
            TimeDisambiguation::EARLIER,
            '2026-03-29T00:30:00Z',
        ];

        yield 'later moves forward' => [
            TimeDisambiguation::LATER,
            '2026-03-29T01:30:00Z',
        ];
    }

    #[DataProvider('gapDataProvider')]
    public function testAtZoneInADaylightSavingGap(
        TimeDisambiguation $disambiguation,
        string $expected,
    ): void {
        $instant = LocalDateTime::of(year: 2026, month: 3, day: 29, hour: 2, minute: 30)->atZone(
            timeZone: TimeZone::parse('Europe/Copenhagen'),
            disambiguation: $disambiguation,
        );

        self::assertTrue($instant->equals(Instant::parse($expected)));
    }

    public function testAtZoneRejectsAnOverlapWhenAskedTo(): void
    {
        $this->expectException(TemporalException::class);
        $this->expectExceptionMessage('is ambiguous in time zone "Europe/Copenhagen"');

        LocalDateTime::of(year: 2026, month: 10, day: 25, hour: 2, minute: 30)->atZone(
            timeZone: TimeZone::parse('Europe/Copenhagen'),
            disambiguation: TimeDisambiguation::REJECT,
        );
    }

    public function testAtZoneRejectsAGapWhenAskedTo(): void
    {
        $this->expectException(TemporalException::class);
        $this->expectExceptionMessage('does not exist in time zone "Europe/Copenhagen"');

        LocalDateTime::of(year: 2026, month: 3, day: 29, hour: 2, minute: 30)->atZone(
            timeZone: TimeZone::parse('Europe/Copenhagen'),
            disambiguation: TimeDisambiguation::REJECT,
        );
    }

    public function testOnDateAndAtStartOfDayPassTheDisambiguationThrough(): void
    {
        $later = LocalTime::of(hour: 2, minute: 30)->onDate(
            date: LocalDate::of(year: 2026, month: 10, day: 25),
            timeZone: TimeZone::parse('Europe/Copenhagen'),
            disambiguation: TimeDisambiguation::LATER,
        );

        self::assertTrue($later->equals(Instant::parse('2026-10-25T01:30:00Z')));
        self::assertTrue(
            LocalDate::of(year: 2026, month: 7, day: 16)->atStartOfDay(
                timeZone: TimeZone::parse('Europe/Copenhagen'),
                disambiguation: TimeDisambiguation::REJECT,
            )->equals(Instant::parse('2026-07-15T22:00:00Z')),
        );
    }
}
