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

namespace Fixture\Model;

use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\LocalDateTime;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Temporal\LocalDateTimeInterface;

#[Table(name: 'local_date_time_records')]
class LocalDateTimeRecord
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[LocalDateTime(nullable: true)]
    public ?LocalDateTimeInterface $startsAt = null;
}
