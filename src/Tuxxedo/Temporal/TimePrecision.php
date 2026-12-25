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

enum TimePrecision
{
    case SECONDS;

    case MILLISECONDS;

    case MICROSECONDS;

    case NANOSECONDS;

    /**
     * @return 0|3|6|9
     */
    public function digits(): int
    {
        return match ($this) {
            self::SECONDS => 0,
            self::MILLISECONDS => 3,
            self::MICROSECONDS => 6,
            self::NANOSECONDS => 9,
        };
    }

    public static function fraction(
        int $nanoseconds,
        ?self $precision,
    ): string {
        $padded = \sprintf('%09d', $nanoseconds);

        if ($precision === null) {
            return $nanoseconds === 0
                ? ''
                : '.' . \rtrim($padded, '0');
        }

        $digits = $precision->digits();

        return $digits === 0
            ? ''
            : '.' . \substr($padded, 0, $digits);
    }
}
