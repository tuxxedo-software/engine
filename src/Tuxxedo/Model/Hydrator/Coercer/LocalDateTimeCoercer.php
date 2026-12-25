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

namespace Tuxxedo\Model\Hydrator\Coercer;

use Tuxxedo\Model\Attribute\Column\DateTimeFormat;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Temporal\LocalDateTime;
use Tuxxedo\Temporal\LocalDateTimeInterface;
use Tuxxedo\Temporal\TimeZone;

class LocalDateTimeCoercer implements CoercerInterface
{
    private const int NANOS_PER_MICROSECOND = 1_000;

    private readonly string $formatString;

    public function __construct(
        DateTimeFormat|string $format = DateTimeFormat::DEFAULT,
    ) {
        $this->formatString = $format instanceof DateTimeFormat
            ? $format->value
            : $format;
    }

    public function hydrate(
        string|int|float|bool $value,
    ): LocalDateTimeInterface {
        if (!\is_string($value)) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: 'string',
                actualType: \get_debug_type($value),
            );
        }

        $dateTime = \DateTimeImmutable::createFromFormat('!' . $this->formatString, $value, TimeZone::utc()->dateTimeZone);

        if ($dateTime === false) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: \sprintf(
                    'string matching format "%s"',
                    $this->formatString,
                ),
                actualType: \sprintf(
                    'string "%s"',
                    $value,
                ),
            );
        }

        return LocalDateTime::of(
            year: (int) $dateTime->format('Y'),
            month: (int) $dateTime->format('n'),
            day: (int) $dateTime->format('j'),
            hour: (int) $dateTime->format('G'),
            minute: (int) $dateTime->format('i'),
            second: (int) $dateTime->format('s'),
            nanosecond: ((int) $dateTime->format('u')) * self::NANOS_PER_MICROSECOND,
        );
    }

    public function dehydrate(
        mixed $value,
    ): string {
        if (!$value instanceof LocalDateTimeInterface) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: LocalDateTimeInterface::class,
                actualType: \get_debug_type($value),
            );
        }

        return $value->format($this->formatString);
    }
}
