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
use Tuxxedo\Temporal\Duration;
use Tuxxedo\Temporal\FixedClock;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\Month;
use Tuxxedo\Temporal\TemporalException;
use Tuxxedo\Temporal\TimePrecision;
use Tuxxedo\Temporal\TimeZone;

class InstantTest extends TestCase
{
    public function testNowUsesGivenClock(): void
    {
        $fixed = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $clock = new FixedClock(
            instant: $fixed,
        );

        self::assertSame($fixed, Instant::now(clock: $clock));
    }

    public function testNowFallsBackToSystemClockWhenOmitted(): void
    {
        $before = \time();
        $now = Instant::now();
        $after = \time();

        self::assertGreaterThanOrEqual($before, $now->toUnixTimestamp());
        self::assertLessThanOrEqual($after, $now->toUnixTimestamp());
    }

    public function testParseAcceptsIso8601(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56Z',
        );

        self::assertSame('2026-01-01T12:34:56+00:00', $instant->toIso8601());
    }

    public function testParseAppliesDefaultTimezone(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01 12:00:00',
            default: TimeZone::parse(input: 'Europe/Copenhagen'),
        );

        self::assertSame(
            'Europe/Copenhagen',
            $instant->toDateTime()->getTimezone()->getName(),
        );
    }

    public function testParseRejectsMalformedInput(): void
    {
        $this->expectException(TemporalException::class);

        Instant::parse(
            input: 'not a date',
        );
    }

    public function testFromUnixTimestampBuildsInstant(): void
    {
        $instant = Instant::fromUnixTimestamp(
            timestamp: 1_756_800_000,
        );

        self::assertSame(1_756_800_000, $instant->toUnixTimestamp());
    }

    public function testFromUnixTimestampAppliesTimezone(): void
    {
        $instant = Instant::fromUnixTimestamp(
            timestamp: 0,
            timeZone: TimeZone::parse(input: 'Europe/Copenhagen'),
        );

        self::assertSame(
            'Europe/Copenhagen',
            $instant->toDateTime()->getTimezone()->getName(),
        );
    }

    public function testFromDateTimeWrapsExisting(): void
    {
        $dateTime = new \DateTimeImmutable(
            datetime: '2026-06-15T09:00:00Z',
        );

        $instant = Instant::fromDateTime(
            dateTime: $dateTime,
        );

        self::assertSame($dateTime, $instant->toDateTime());
        self::assertSame(0, $instant->nanosecondFraction);
    }

    public function testFromDateTimeKeepsTheNanosecondFraction(): void
    {
        $instant = Instant::fromDateTime(
            dateTime: new \DateTimeImmutable(
                datetime: '2026-06-15T09:00:00.123456Z',
            ),
            nanosecondFraction: 789,
        );

        self::assertSame(789, $instant->nanosecondFraction);
        self::assertSame(
            '2026-06-15T09:00:00.123456789+00:00',
            $instant->toIso8601(TimePrecision::NANOSECONDS),
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function outOfRangeNanosecondFractionDataProvider(): \Generator
    {
        yield 'negative' => [
            -1,
        ];

        yield 'a whole microsecond' => [
            1_000,
        ];
    }

    #[DataProvider('outOfRangeNanosecondFractionDataProvider')]
    public function testFromDateTimeRejectsAnOutOfRangeNanosecondFraction(
        int $nanosecondFraction,
    ): void {
        $this->expectException(TemporalException::class);
        $this->expectExceptionMessage('Nanosecond fraction must be in [0, 1000)');

        Instant::fromDateTime(
            dateTime: new \DateTimeImmutable(
                datetime: '2026-06-15T09:00:00Z',
            ),
            nanosecondFraction: $nanosecondFraction,
        );
    }

    public function testPlusAddsDuration(): void
    {
        $start = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $result = $start->plus(
            duration: Duration::fromSeconds(seconds: 90),
        );

        self::assertSame($start->toUnixTimestamp() + 90, $result->toUnixTimestamp());
    }

    public function testMinusSubtractsDuration(): void
    {
        $start = Instant::parse(
            input: '2026-01-01T00:01:30Z',
        );

        $result = $start->minus(
            duration: Duration::fromSeconds(seconds: 60),
        );

        self::assertSame($start->toUnixTimestamp() - 60, $result->toUnixTimestamp());
    }

    public function testPlusNegativeDurationGoesBackward(): void
    {
        $start = Instant::parse(
            input: '2026-01-01T00:01:00Z',
        );

        $result = $start->plus(
            duration: Duration::fromSeconds(seconds: 30)->negate(),
        );

        self::assertSame($start->toUnixTimestamp() - 30, $result->toUnixTimestamp());
    }

    public function testPlusCarriesSubsecondPrecision(): void
    {
        $start = Instant::fromUnixTimestamp(
            timestamp: 100,
        );

        $result = $start->plus(
            duration: Duration::fromSeconds(seconds: 0, nanoseconds: 250_000_000),
        );

        self::assertSame(100, $result->toUnixTimestamp());
        self::assertSame('250000', $result->toDateTime()->format(format: 'u'));
    }

    public function testDifferencePositive(): void
    {
        $earlier = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $later = Instant::parse(
            input: '2026-01-01T00:01:00Z',
        );

        $diff = $later->difference(
            other: $earlier,
        );

        self::assertSame(60, $diff->seconds);
        self::assertFalse($diff->negative);
    }

    public function testDifferenceNegative(): void
    {
        $earlier = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $later = Instant::parse(
            input: '2026-01-01T00:01:00Z',
        );

        $diff = $earlier->difference(
            other: $later,
        );

        self::assertSame(60, $diff->seconds);
        self::assertTrue($diff->negative);
    }

    public function testDifferenceOfSameInstantIsZero(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        self::assertTrue(
            $instant->difference(other: $instant)->isZero(),
        );
    }

    public function testIsBeforeAndIsAfter(): void
    {
        $earlier = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $later = Instant::parse(
            input: '2026-01-01T00:01:00Z',
        );

        self::assertTrue($earlier->isBefore(other: $later));
        self::assertTrue($later->isAfter(other: $earlier));
        self::assertFalse($earlier->isAfter(other: $later));
        self::assertFalse($later->isBefore(other: $earlier));
    }

    public function testEqualsRequiresIdenticalMoment(): void
    {
        $a = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $b = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        self::assertTrue($a->equals(other: $b));
    }

    public function testEqualsFalseForDifferentMoment(): void
    {
        $a = Instant::parse(
            input: '2026-01-01T00:00:00Z',
        );

        $b = Instant::parse(
            input: '2026-01-01T00:00:01Z',
        );

        self::assertFalse($a->equals(other: $b));
    }

    public function testFormatUsesPhpGrammar(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56Z',
        );

        self::assertSame(
            '2026-01-01 12:34:56',
            $instant->format(pattern: 'Y-m-d H:i:s'),
        );
    }

    public function testToIso8601AndToAtomAreEqual(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56Z',
        );

        self::assertSame($instant->toIso8601(), $instant->toAtom());
    }

    /**
     * @return \Generator<string, array{TimePrecision, string}>
     */
    public static function iso8601PrecisionDataProvider(): \Generator
    {
        yield 'seconds' => [
            TimePrecision::SECONDS,
            '2026-01-01T12:34:56+01:00',
        ];

        yield 'milliseconds' => [
            TimePrecision::MILLISECONDS,
            '2026-01-01T12:34:56.123+01:00',
        ];

        yield 'microseconds' => [
            TimePrecision::MICROSECONDS,
            '2026-01-01T12:34:56.123456+01:00',
        ];

        yield 'nanoseconds' => [
            TimePrecision::NANOSECONDS,
            '2026-01-01T12:34:56.123456789+01:00',
        ];
    }

    #[DataProvider('iso8601PrecisionDataProvider')]
    public function testToIso8601WithPrecision(
        TimePrecision $precision,
        string $expected,
    ): void {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56.123456789+01:00',
        );

        self::assertSame(
            $expected,
            $instant->toIso8601(
                precision: $precision,
            ),
        );
    }

    public function testToIso8601DefaultsToTheShortestExactFraction(): void
    {
        self::assertSame(
            '2026-01-01T12:34:56.123456789+01:00',
            Instant::parse(input: '2026-01-01T12:34:56.123456789+01:00')->toIso8601(),
        );

        self::assertSame(
            '2026-01-01T12:34:56.5+01:00',
            Instant::parse(input: '2026-01-01T12:34:56.500+01:00')->toIso8601(),
        );

        self::assertSame(
            '2026-01-01T12:34:56+01:00',
            Instant::parse(input: '2026-01-01T12:34:56.000+01:00')->toIso8601(),
        );
    }

    public function testToIso8601TruncatesInsteadOfRounding(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56.999999999Z',
        );

        self::assertSame(
            '2026-01-01T12:34:56.999+00:00',
            $instant->toIso8601(
                precision: TimePrecision::MILLISECONDS,
            ),
        );

        self::assertSame(
            '2026-01-01T12:34:56+00:00',
            $instant->toIso8601(
                precision: TimePrecision::SECONDS,
            ),
        );
    }

    public function testToIso8601PadsAZeroFraction(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56Z',
        );

        self::assertSame(
            '2026-01-01T12:34:56.000000000+00:00',
            $instant->toIso8601(
                precision: TimePrecision::NANOSECONDS,
            ),
        );
    }

    public function testToIso8601KeepsLeadingZerosInTheFraction(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56.000001002Z',
        );

        self::assertSame(
            '2026-01-01T12:34:56.000001002+00:00',
            $instant->toIso8601(
                precision: TimePrecision::NANOSECONDS,
            ),
        );
    }

    public function testToRfc3339Format(): void
    {
        $instant = Instant::parse(
            input: '2026-01-01T12:34:56Z',
        );

        self::assertSame('2026-01-01T12:34:56+00:00', $instant->toRfc3339());
    }

    public function testMinusAcrossEpochCarriesNanoseconds(): void
    {
        $start = Instant::fromUnixTimestamp(
            timestamp: 0,
        );

        $result = $start->minus(
            duration: Duration::fromNanoseconds(nanoseconds: 5),
        );

        self::assertSame(-1, $result->toUnixTimestamp());
        self::assertSame('999999', $result->toDateTime()->format(format: 'u'));
        self::assertSame(995, $result->nanosecondFraction);
    }

    public function testToDateTimeReturnsWrappedValue(): void
    {
        $dateTime = new \DateTimeImmutable(
            datetime: '2026-01-01T00:00:00Z',
        );

        $instant = Instant::fromDateTime(
            dateTime: $dateTime,
        );

        self::assertSame($dateTime, $instant->toDateTime());
    }

    public function testDayOfWeekReturnsIsoWeekday(): void
    {
        $instant = Instant::parse(
            input: '2026-01-05T00:00:00Z',
        );

        self::assertSame(DayOfWeek::MONDAY, $instant->dayOfWeek());
    }

    public function testMonthReturnsCalendarMonth(): void
    {
        $instant = Instant::parse(
            input: '2026-07-15T00:00:00Z',
        );

        self::assertSame(Month::JULY, $instant->month());
    }

    public function testWithTimeZoneShiftsPresentationZone(): void
    {
        $instant = Instant::parse(
            input: '2026-07-16T12:00:00Z',
        );

        $shifted = $instant->withTimeZone(
            timeZone: TimeZone::parse(input: 'America/New_York'),
        );

        self::assertSame(
            'America/New_York',
            $shifted->toDateTime()->getTimezone()->getName(),
        );

        self::assertSame($instant->toUnixTimestamp(), $shifted->toUnixTimestamp());
    }

    public function testWithTimeZonePreservesNanosecondFraction(): void
    {
        $instant = Instant::fromUnixTimestamp(timestamp: 0)
            ->minus(duration: Duration::fromNanoseconds(nanoseconds: 5));

        $shifted = $instant->withTimeZone(timeZone: TimeZone::utc());

        self::assertSame($instant->nanosecondFraction, $shifted->nanosecondFraction);
    }

    public function testParseKeepsNanosecondFraction(): void
    {
        $instant = Instant::parse(
            input: '2026-12-06T15:00:00.123456789+01:00',
        );

        self::assertSame(
            '123456',
            $instant->toDateTime()->format(format: 'u'),
        );

        self::assertSame(
            789,
            $instant->nanosecondFraction,
        );
    }

    public function testToIso8601WithSecondsPrecisionOmitsFraction(): void
    {
        $instant = Instant::parse(
            input: '2026-12-06T15:00:00.123456789+01:00',
        );

        self::assertSame(
            '2026-12-06T15:00:00+01:00',
            $instant->toIso8601(
                precision: TimePrecision::SECONDS,
            ),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function toRfc9557DataProvider(): iterable
    {
        yield 'whole seconds' => [
            '2026-12-06T15:00:00+01:00',
            '2026-12-06T15:00:00+01:00',
        ];

        yield 'tenths' => [
            '2026-12-06T15:00:00.5+01:00',
            '2026-12-06T15:00:00.5+01:00',
        ];

        yield 'trailing zeros trimmed' => [
            '2026-12-06T15:00:00.120+01:00',
            '2026-12-06T15:00:00.12+01:00',
        ];

        yield 'microseconds' => [
            '2026-12-06T15:00:00.000001+01:00',
            '2026-12-06T15:00:00.000001+01:00',
        ];

        yield 'nanoseconds' => [
            '2026-12-06T15:00:00.123456789+01:00',
            '2026-12-06T15:00:00.123456789+01:00',
        ];

        yield 'named zone' => [
            '2026-12-06T15:00:00+01:00[Europe/Copenhagen]',
            '2026-12-06T15:00:00+01:00[Europe/Copenhagen]',
        ];

        yield 'named zone with nanoseconds' => [
            '2026-07-16T12:00:00.000000007+02:00[Europe/Copenhagen]',
            '2026-07-16T12:00:00.000000007+02:00[Europe/Copenhagen]',
        ];
    }

    #[DataProvider('toRfc9557DataProvider')]
    public function testToRfc9557(
        string $input,
        string $expected,
    ): void {
        $instant = Instant::parse(
            input: $input,
        );

        self::assertSame(
            $expected,
            $instant->toRfc9557(),
        );
    }

    public function testParseZoneSuffixKeepsMomentAndNamesZone(): void
    {
        $instant = Instant::parse(
            input: '2026-07-16T12:00:00+02:00[Europe/Copenhagen]',
        );

        self::assertSame(
            'Europe/Copenhagen',
            $instant->toDateTime()->getTimezone()->getName(),
        );

        self::assertTrue(
            $instant->equals(
                Instant::parse(
                    input: '2026-07-16T10:00:00Z',
                ),
            ),
        );
    }

    public function testParseRejectsAnOffsetThatDisagreesWithTheZoneSuffix(): void
    {
        $this->expectException(TemporalException::class);
        $this->expectExceptionMessage('offset "+00:00" does not match time zone "Europe/Copenhagen"');

        Instant::parse(
            input: '2026-07-16T12:00:00+00:00[Europe/Copenhagen]',
        );
    }

    public function testParseAcceptsBothOffsetsOfADaylightSavingOverlap(): void
    {
        $summer = Instant::parse(
            input: '2026-10-25T02:30:00+02:00[Europe/Copenhagen]',
        );

        $winter = Instant::parse(
            input: '2026-10-25T02:30:00+01:00[Europe/Copenhagen]',
        );

        self::assertTrue(
            $summer->equals(
                Instant::parse(
                    input: '2026-10-25T00:30:00Z',
                ),
            ),
        );

        self::assertTrue(
            $winter->equals(
                Instant::parse(
                    input: '2026-10-25T01:30:00Z',
                ),
            ),
        );
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function equivalentInputDataProvider(): \Generator
    {
        yield 'seconds are optional' => [
            '2026-07-16T13:05Z',
            '2026-07-16T13:05:00Z',
        ];

        yield 'compact offset' => [
            '2026-07-16T13:05:00+0200',
            '2026-07-16T11:05:00Z',
        ];

        yield 'lowercase separator and zulu' => [
            '2026-07-16t13:05:00z',
            '2026-07-16T13:05:00Z',
        ];

        yield 'space separator' => [
            '2026-07-16 13:05:00+00:00',
            '2026-07-16T13:05:00Z',
        ];

        yield 'leap day' => [
            '2028-02-29',
            '2028-02-29T00:00:00',
        ];
    }

    #[DataProvider('equivalentInputDataProvider')]
    public function testParseAcceptsEquivalentStrictForms(
        string $input,
        string $expected,
    ): void {
        self::assertTrue(
            Instant::parse(input: $input)->equals(
                Instant::parse(input: $expected),
            ),
        );
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function nonStrictInputDataProvider(): \Generator
    {
        yield 'empty' => [
            '',
        ];

        yield 'now' => [
            'now',
        ];

        yield 'relative word' => [
            'tomorrow',
        ];

        yield 'relative offset' => [
            '+1 day',
        ];

        yield 'unix timestamp' => [
            '@1700000000',
        ];

        yield 'free text' => [
            'Dec 25 2026',
        ];

        yield 'day overflow' => [
            '2026-02-30T10:00:00Z',
        ];

        yield 'no leap day' => [
            '2026-02-29',
        ];

        yield 'month overflow' => [
            '2026-13-01',
        ];

        yield 'hour overflow' => [
            '2026-01-01T24:00:00Z',
        ];

        yield 'minute overflow' => [
            '2026-01-01T12:60:00Z',
        ];

        yield 'leap second' => [
            '2026-01-01T12:00:60Z',
        ];

        yield 'offset overflow' => [
            '2026-01-01T12:00:00+24:00',
        ];

        yield 'offset without time' => [
            '2026-01-15Z',
        ];

        yield 'fraction without seconds' => [
            '2026-01-01T12:00.5Z',
        ];

        yield 'trailing newline' => [
            "2026-01-01T12:00:00Z\n",
        ];
    }

    #[DataProvider('nonStrictInputDataProvider')]
    public function testParseRejectsNonStrictInput(
        string $input,
    ): void {
        $this->expectException(TemporalException::class);

        Instant::parse(
            input: $input,
        );
    }

    public function testParseZoneSuffixWithoutOffsetUsesZone(): void
    {
        $instant = Instant::parse(
            input: '2026-07-16T12:00:00[Europe/Copenhagen]',
        );

        self::assertTrue(
            $instant->equals(
                Instant::parse(
                    input: '2026-07-16T10:00:00Z',
                ),
            ),
        );
    }

    public function testParseRejectsUnknownZoneSuffix(): void
    {
        $this->expectException(TemporalException::class);

        Instant::parse(
            input: '2026-07-16T12:00:00+02:00[Mars/Olympus_Mons]',
        );
    }

    public function testToRfc9557RoundTripsThroughParse(): void
    {
        $instant = Instant::now()
            ->withTimeZone(timeZone: TimeZone::parse(input: 'Europe/Copenhagen'))
            ->plus(duration: Duration::fromNanoseconds(nanoseconds: 7));

        $parsed = Instant::parse(
            input: $instant->toRfc9557(),
        );

        self::assertTrue(
            $parsed->equals($instant),
        );

        self::assertSame(
            'Europe/Copenhagen',
            $parsed->toDateTime()->getTimezone()->getName(),
        );
    }
}
