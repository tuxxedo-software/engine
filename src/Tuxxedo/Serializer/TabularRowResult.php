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

namespace Tuxxedo\Serializer;

use Tuxxedo\Validator\ViolationInterface;

readonly class TabularRowResult implements TabularRowResultInterface
{
    /**
     * @param list<ViolationInterface> $violations
     */
    public function __construct(
        public int $rowNumber,
        public ?object $value,
        public array $violations = [],
    ) {
    }
}
