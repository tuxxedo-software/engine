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

namespace Fixture\Model\BehaviorValidation;

use Tuxxedo\Model\Attribute\Column\CreatedAt;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Validator\Rule\NotNull\NotNullRule;

#[Table(name: 'behavior_validated_items')]
class BehaviorValidatedItem
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'record_id')]
    public int $recordId = 0;

    #[Varchar(length: 10)]
    public string $name = '';

    #[CreatedAt]
    #[NotNullRule]
    public ?InstantInterface $createdAt = null;
}
