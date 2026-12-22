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

use Tuxxedo\Temporal\LocalDate;

class Parcel
{
    public function __construct(
        public readonly int $id,
        public readonly string $label,
        public readonly ?LocalDate $shippedOn = null,
        public readonly ?string $note = null,
        public readonly ?float $weight = null,
        public readonly ?bool $fragile = null,
    ) {
    }
}
