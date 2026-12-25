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

namespace Tuxxedo\Temporal;

class LocalDateTime implements LocalDateTimeInterface
{
    private const int NANOS_PER_MICROSECOND = 1_000;

    private const int SECONDS_PER_DAY = 86_400;

    private function __construct(
        public readonly LocalDateInterface $date,
        public readonly LocalTimeInterface $time,
    ) {
    }

    public static function of(
        int $year,
        int $month,
        int $day,
        int $hour = 0,
        int $minute = 0,
        int $second = 0,
        int $nanosecond = 0,
    ): self {
        return new self(
            date: LocalDate::of(
                year: $year,
                month: $month,
                day: $day,
            ),
            time: LocalTime::of(
                hour: $hour,
                minute: $minute,
                second: $second,
                nanosecond: $nanosecond,
            ),
        );
    }

    public static function fromDateAndTime(
        LocalDateInterface $date,
        LocalTimeInterface $time,
    ): self {
        return new self(
            date: $date,
            time: $time,
        );
    }

    public static function parse(
        string $input,
    ): self {
        if (\preg_match(
            pattern: '/^(-?\d{4,})-(\d{2})-(\d{2})[Tt ](\d{2}):(\d{2})(?::(\d{2})(?:\.(\d{1,9}))?)?$/D',
            subject: $input,
            matches: $matches,
        ) !== 1) {
            throw TemporalException::fromMalformedLocalDateTime(
                input: $input,
            );
        }

        return self::of(
            year: (int) $matches[1],
            month: (int) $matches[2],
            day: (int) $matches[3],
            hour: (int) $matches[4],
            minute: (int) $matches[5],
            second: (int) ($matches[6] ?? 0),
            nanosecond: (int) \str_pad($matches[7] ?? '', 9, '0'),
        );
    }

    public static function fromInstant(
        InstantInterface $instant,
        TimeZoneInterface $timeZone,
    ): self {
        return new self(
            date: LocalDate::fromInstant(
                instant: $instant,
                timeZone: $timeZone,
            ),
            time: LocalTime::fromInstant(
                instant: $instant,
                timeZone: $timeZone,
            ),
        );
    }

    public function equals(
        LocalDateTimeInterface $other,
    ): bool {
        return $this->date->equals($other->date) && $this->time->equals($other->time);
    }

    public function isBefore(
        LocalDateTimeInterface $other,
    ): bool {
        if ($this->date->equals($other->date)) {
            return $this->time->isBefore($other->time);
        }

        return $this->date->isBefore($other->date);
    }

    public function isAfter(
        LocalDateTimeInterface $other,
    ): bool {
        if ($this->date->equals($other->date)) {
            return $this->time->isAfter($other->time);
        }

        return $this->date->isAfter($other->date);
    }

    public function atZone(
        TimeZoneInterface $timeZone,
        TimeDisambiguation $disambiguation = TimeDisambiguation::COMPATIBLE,
    ): InstantInterface {
        $zone = $timeZone->dateTimeZone;
        $wallClock = $this->toUtcDateTime()->getTimestamp();
        $offsets = \array_values(
            \array_unique(
                [
                    self::offsetAt(
                        zone: $zone,
                        timestamp: $wallClock - self::SECONDS_PER_DAY,
                    ),
                    self::offsetAt(
                        zone: $zone,
                        timestamp: $wallClock + self::SECONDS_PER_DAY,
                    ),
                ],
            ),
        );

        $candidates = [];
        $valid = [];

        foreach ($offsets as $offset) {
            $candidate = $wallClock - $offset;
            $candidates[] = $candidate;
            $actualOffset = self::offsetAt(
                zone: $zone,
                timestamp: $candidate,
            );

            if ($actualOffset === $offset) {
                $valid[] = $candidate;
            }
        }

        if (\sizeof($valid) === 1) {
            return $this->instantAt(
                timestamp: $valid[0],
                zone: $zone,
            );
        }

        if ($disambiguation === TimeDisambiguation::REJECT) {
            throw $valid === []
                ? TemporalException::fromNonexistentLocalDateTime(
                    localDateTime: $this->toIso8601(),
                    timeZone: $timeZone->name,
                )
                : TemporalException::fromAmbiguousLocalDateTime(
                    localDateTime: $this->toIso8601(),
                    timeZone: $timeZone->name,
                );
        }

        $pool = $valid === []
            ? $candidates
            : $valid;

        $later = $disambiguation === TimeDisambiguation::LATER || ($disambiguation === TimeDisambiguation::COMPATIBLE && $valid === []);

        return $this->instantAt(
            timestamp: $later
                ? \max($pool)
                : \min($pool),
            zone: $zone,
        );
    }

    public function format(
        string $pattern,
    ): string {
        return $this->toUtcDateTime()->format($pattern);
    }

    public function toIso8601(
        ?TimePrecision $precision = null,
    ): string {
        return $this->date->toIso8601() . 'T' . $this->time->toIso8601(
            precision: $precision,
        );
    }

    public function plusDays(
        int $days,
    ): self {
        return new self(
            date: $this->date->plusDays(days: $days),
            time: $this->time,
        );
    }

    public function plusMonths(
        int $months,
    ): self {
        return new self(
            date: $this->date->plusMonths(months: $months),
            time: $this->time,
        );
    }

    public function plusYears(
        int $years,
    ): self {
        return new self(
            date: $this->date->plusYears(years: $years),
            time: $this->time,
        );
    }

    public function minusDays(
        int $days,
    ): self {
        return $this->plusDays(days: -$days);
    }

    public function minusMonths(
        int $months,
    ): self {
        return $this->plusMonths(months: -$months);
    }

    public function minusYears(
        int $years,
    ): self {
        return $this->plusYears(years: -$years);
    }

    private function toUtcDateTime(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable(
            datetime: '@0',
        ))
            ->setDate(
                year: $this->date->year,
                month: $this->date->month->value,
                day: $this->date->day,
            )
            ->setTime(
                hour: $this->time->hour,
                minute: $this->time->minute,
                second: $this->time->second,
                microsecond: \intdiv($this->time->nanosecond, self::NANOS_PER_MICROSECOND),
            );
    }

    private function instantAt(
        int $timestamp,
        \DateTimeZone $zone,
    ): InstantInterface {
        $dateTime = \DateTimeImmutable::createFromFormat(
            format: 'U.u',
            datetime: \sprintf(
                '%d.%06d',
                $timestamp,
                \intdiv($this->time->nanosecond, self::NANOS_PER_MICROSECOND),
            ),
        );

        if ($dateTime === false) {
            throw TemporalException::fromMalformedLocalDateTime( // @codeCoverageIgnore
                input: $this->toIso8601(),                       // @codeCoverageIgnore
            );                                                   // @codeCoverageIgnore
        }

        return Instant::fromDateTime(
            dateTime: $dateTime->setTimezone(
                timezone: $zone,
            ),
            nanosecondFraction: $this->time->nanosecond % self::NANOS_PER_MICROSECOND,
        );
    }

    private static function offsetAt(
        \DateTimeZone $zone,
        int $timestamp,
    ): int {
        return $zone->getOffset(
            new \DateTimeImmutable(
                datetime: '@' . $timestamp,
            ),
        );
    }
}
