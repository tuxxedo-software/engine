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

namespace Fixture\Serializer;

use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalTime;

class Delivery
{
    public function __construct(
        public readonly int $id,
        public readonly string $label,
        public readonly float $weight,
        public readonly bool $signed,
        public readonly Status $status,
        public readonly LocalDate $day,
        public readonly LocalTime $window,
        public readonly Instant $at,
        public readonly ?Address $address = null,
        public readonly ?string $note = null,
    ) {
    }
}
