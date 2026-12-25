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

interface TabularRowResultInterface
{
    public int $rowNumber {
        get;
    }

    public ?object $value {
        get;
    }

    /**
     * @var list<ViolationInterface>
     */
    public array $violations {
        get;
    }
}
