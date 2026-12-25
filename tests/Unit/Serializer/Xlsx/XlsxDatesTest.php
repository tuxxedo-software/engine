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

namespace Unit\Serializer\Xlsx;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Serializer\Xlsx\XlsxDates;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalDateTime;
use Tuxxedo\Temporal\LocalTime;
use Tuxxedo\Temporal\TimeZone;

class XlsxDatesTest extends TestCase
{
    /**
     * @return \Generator<array{0: string, 1: class-string, 2: array{0: string, 1: int}|null}>
     */
    public static function serialProvider(): \Generator
    {
        yield [
            '2026-12-22',
            LocalDate::class,
            [
                '46378',
                XlsxDates::STYLE_DATE,
            ],
        ];

        yield [
            '1900-01-01',
            LocalDate::class,
            [
                '1',
                XlsxDates::STYLE_DATE,
            ],
        ];

        yield [
            '1900-02-28',
            LocalDate::class,
            [
                '59',
                XlsxDates::STYLE_DATE,
            ],
        ];

        yield [
            '1900-03-01',
            LocalDate::class,
            [
                '61',
                XlsxDates::STYLE_DATE,
            ],
        ];

        yield [
            '1899-12-31',
            LocalDate::class,
            null,
        ];

        yield [
            '12:00:00',
            LocalTime::class,
            [
                '0.5',
                XlsxDates::STYLE_TIME,
            ],
        ];

        yield [
            '2026-12-22T12:00:00Z',
            Instant::class,
            [
                '46378.5',
                XlsxDates::STYLE_DATE_TIME,
            ],
        ];

        yield [
            '2026-12-22T12:00:00.500',
            LocalDateTime::class,
            [
                (string) ((Instant::parse('2026-12-22T12:00:00Z')->toUnixTimestamp() + 0.5) / 86_400 + 25_569),
                XlsxDates::STYLE_DATE_TIME,
            ],
        ];

        yield [
            '2026-12-22T12:00:00Z',
            LocalDateTime::class,
            null,
        ];

        yield [
            'not a date',
            LocalDate::class,
            null,
        ];

        yield [
            '2026-12-22',
            \stdClass::class,
            null,
        ];
    }

    /**
     * @param class-string $typeName
     * @param array{0: string, 1: int}|null $expected
     */
    #[DataProvider('serialProvider')]
    public function testToSerial(
        string $value,
        string $typeName,
        ?array $expected,
    ): void {
        self::assertSame($expected, XlsxDates::toSerial($value, $typeName, TimeZone::utc()));
    }

    public function testToSerialWritesAnInstantAsItsWallClockInTheTimeZone(): void
    {
        self::assertSame(
            [
                '46378.5',
                XlsxDates::STYLE_DATE_TIME,
            ],
            XlsxDates::toSerial('2026-12-22T11:00:00Z', Instant::class, TimeZone::parse('Europe/Copenhagen')),
        );
    }

    /**
     * @return \Generator<array{0: float, 1: string, 2: bool, 3: string}>
     */
    public static function fromSerialProvider(): \Generator
    {
        yield [
            46378.0,
            XlsxDates::KIND_DATE,
            false,
            '2026-12-22',
        ];

        yield [
            44916.0,
            XlsxDates::KIND_DATE,
            true,
            '2026-12-22',
        ];

        yield [
            1.0,
            XlsxDates::KIND_DATE,
            false,
            '1900-01-01',
        ];

        yield [
            46378.5,
            XlsxDates::KIND_DATE_TIME,
            false,
            '2026-12-22T12:00:00',
        ];

        yield [
            46378.5 + 0.25 / 86_400,
            XlsxDates::KIND_DATE_TIME,
            false,
            '2026-12-22T12:00:00.250',
        ];

        yield [
            0.5,
            XlsxDates::KIND_TIME,
            false,
            '12:00:00',
        ];

        yield [
            46378.75 + 0.5 / 86_400,
            XlsxDates::KIND_TIME,
            false,
            '18:00:00.500',
        ];
    }

    #[DataProvider('fromSerialProvider')]
    public function testFromSerial(
        float $serial,
        string $kind,
        bool $date1904,
        string $expected,
    ): void {
        self::assertSame($expected, XlsxDates::fromSerial($serial, $kind, $date1904));
    }

    /**
     * @return \Generator<array{0: int, 1: string|null, 2: string|null}>
     */
    public static function kindProvider(): \Generator
    {
        yield [
            14,
            null,
            XlsxDates::KIND_DATE,
        ];

        yield [
            18,
            null,
            XlsxDates::KIND_TIME,
        ];

        yield [
            46,
            null,
            XlsxDates::KIND_TIME,
        ];

        yield [
            22,
            null,
            XlsxDates::KIND_DATE_TIME,
        ];

        yield [
            0,
            null,
            null,
        ];

        yield [
            164,
            'yyyy-mm-dd',
            XlsxDates::KIND_DATE,
        ];

        yield [
            165,
            'hh:mm:ss',
            XlsxDates::KIND_TIME,
        ];

        yield [
            166,
            'yyyy-mm-dd hh:mm',
            XlsxDates::KIND_DATE_TIME,
        ];

        yield [
            167,
            '[h]:mm:ss',
            XlsxDates::KIND_TIME,
        ];

        yield [
            168,
            'mmm',
            XlsxDates::KIND_DATE,
        ];

        yield [
            169,
            '0.00',
            null,
        ];

        yield [
            170,
            '"Day" 0',
            null,
        ];

        yield [
            171,
            '[Red]#,##0',
            null,
        ];
    }

    #[DataProvider('kindProvider')]
    public function testKind(
        int $formatId,
        ?string $formatCode,
        ?string $expected,
    ): void {
        self::assertSame($expected, XlsxDates::kind($formatId, $formatCode));
    }
}
