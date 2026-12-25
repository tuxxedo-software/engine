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

interface LocalDateTimeInterface extends Iso8601Interface, FormattableInterface
{
    public LocalDateInterface $date {
        get;
    }

    public LocalTimeInterface $time {
        get;
    }

    public function toIso8601(
        ?TimePrecision $precision = null,
    ): string;

    public function equals(
        LocalDateTimeInterface $other,
    ): bool;

    public function isBefore(
        LocalDateTimeInterface $other,
    ): bool;

    public function isAfter(
        LocalDateTimeInterface $other,
    ): bool;

    /**
     * @throws TemporalException
     */
    public function atZone(
        TimeZoneInterface $timeZone,
        TimeDisambiguation $disambiguation = TimeDisambiguation::COMPATIBLE,
    ): InstantInterface;

    public function plusDays(
        int $days,
    ): self;

    public function plusMonths(
        int $months,
    ): self;

    public function plusYears(
        int $years,
    ): self;

    public function minusDays(
        int $days,
    ): self;

    public function minusMonths(
        int $months,
    ): self;

    public function minusYears(
        int $years,
    ): self;
}
