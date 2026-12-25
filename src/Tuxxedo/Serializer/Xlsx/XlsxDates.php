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

namespace Tuxxedo\Serializer\Xlsx;

use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalDateInterface;
use Tuxxedo\Temporal\LocalDateTime;
use Tuxxedo\Temporal\LocalDateTimeInterface;
use Tuxxedo\Temporal\LocalTime;
use Tuxxedo\Temporal\LocalTimeInterface;
use Tuxxedo\Temporal\TemporalException;
use Tuxxedo\Temporal\TimeZone;
use Tuxxedo\Temporal\TimeZoneInterface;

class XlsxDates
{
    public const string KIND_DATE = 'date';
    public const string KIND_TIME = 'time';
    public const string KIND_DATE_TIME = 'datetime';

    public const int STYLE_DATE = 1;
    public const int STYLE_TIME = 2;
    public const int STYLE_DATE_TIME = 3;

    private const int SECONDS_PER_DAY = 86_400;
    private const int MILLISECONDS_PER_DAY = 86_400_000;
    private const int UNIX_EPOCH_1900 = 25_569;
    private const int UNIX_EPOCH_1904 = 24_107;
    private const int FIRST_REAL_SERIAL = 61;

    /**
     * @return array{0: string, 1: int}|null
     */
    public static function toSerial(
        string $value,
        string $typeName,
        TimeZoneInterface $timeZone,
    ): ?array {
        try {
            if (\is_a($typeName, LocalDateInterface::class, true)) {
                $date = LocalDate::parse($value);
                $timestamp = \gmmktime(0, 0, 0, $date->month->value, $date->day, $date->year);

                return self::dateSerial(
                    seconds: (float) $timestamp,
                    style: self::STYLE_DATE,
                );
            }

            if (\is_a($typeName, LocalTimeInterface::class, true)) {
                $time = LocalTime::parse($value);
                $seconds = $time->hour * 3600 + $time->minute * 60 + $time->second + $time->nanosecond / 1_000_000_000;

                return [
                    (string) ($seconds / self::SECONDS_PER_DAY),
                    self::STYLE_TIME,
                ];
            }

            if (\is_a($typeName, LocalDateTimeInterface::class, true)) {
                $dateTime = LocalDateTime::parse($value);
                $wallClock = $dateTime->atZone(TimeZone::utc());

                return self::dateSerial(
                    seconds: $wallClock->toUnixTimestamp() + $dateTime->time->nanosecond / 1_000_000_000,
                    style: self::STYLE_DATE_TIME,
                );
            }

            if (\is_a($typeName, InstantInterface::class, true)) {
                $instant = Instant::parse($value);
                $offset = $timeZone->dateTimeZone->getOffset($instant->dateTime);

                return self::dateSerial(
                    seconds: $instant->toUnixTimestamp() + $offset + (int) $instant->dateTime->format('u') / 1_000_000,
                    style: self::STYLE_DATE_TIME,
                );
            }
        } catch (TemporalException) {
            return null;
        }

        return null;
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private static function dateSerial(
        float $seconds,
        int $style,
    ): ?array {
        $serial = $seconds / self::SECONDS_PER_DAY + self::UNIX_EPOCH_1900;

        if ($serial < self::FIRST_REAL_SERIAL) {
            $serial--;
        }

        if ($serial < 1) {
            return null;
        }

        return [
            (string) $serial,
            $style,
        ];
    }

    public static function fromSerial(
        float $serial,
        string $kind,
        bool $date1904,
    ): string {
        if ($kind === self::KIND_TIME) {
            $milliseconds = (int) \round(($serial - \floor($serial)) * self::MILLISECONDS_PER_DAY) % self::MILLISECONDS_PER_DAY;

            return self::time($milliseconds);
        }

        if (!$date1904 && $serial < self::FIRST_REAL_SERIAL) {
            $serial++;
        }

        $epoch = $date1904
            ? self::UNIX_EPOCH_1904
            : self::UNIX_EPOCH_1900;

        $milliseconds = (int) \round(($serial - $epoch) * self::MILLISECONDS_PER_DAY);
        $seconds = (int) \floor($milliseconds / 1000);
        $fraction = $milliseconds - $seconds * 1000;

        if ($kind === self::KIND_DATE) {
            return \gmdate('Y-m-d', $seconds);
        }

        return \gmdate('Y-m-d\TH:i:s', $seconds) . self::fraction($fraction);
    }

    public static function kind(
        int $formatId,
        ?string $formatCode,
    ): ?string {
        if ($formatCode !== null) {
            $code = \strtolower(\preg_replace('/"[^"]*"|\[[^]]*]|\\\\.|[_*]./', '', $formatCode) ?? '');
            $hasTime = \str_contains($code, 'h') || \str_contains($code, 's');
            $hasDate = \str_contains($code, 'y') || \str_contains($code, 'd') || (!$hasTime && \str_contains($code, 'm'));

            if ($hasDate && $hasTime) {
                return self::KIND_DATE_TIME;
            }

            if ($hasTime) {
                return self::KIND_TIME;
            }

            return $hasDate
                ? self::KIND_DATE
                : null;
        }

        if ($formatId >= 14 && $formatId <= 17) {
            return self::KIND_DATE;
        }

        if (($formatId >= 18 && $formatId <= 21) || ($formatId >= 45 && $formatId <= 47)) {
            return self::KIND_TIME;
        }

        return $formatId === 22
            ? self::KIND_DATE_TIME
            : null;
    }

    private static function time(
        int $milliseconds,
    ): string {
        $seconds = \intdiv($milliseconds, 1000);

        return \sprintf(
            '%02d:%02d:%02d',
            \intdiv($seconds, 3600),
            \intdiv($seconds % 3600, 60),
            $seconds % 60,
        ) . self::fraction($milliseconds % 1000);
    }

    private static function fraction(
        int $milliseconds,
    ): string {
        return $milliseconds > 0
            ? \sprintf('.%03d', $milliseconds)
            : '';
    }
}
