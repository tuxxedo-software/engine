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

namespace Fixture\Model\Broken;

use Fixture\Model\Pivot\PivotCategory;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Relation\MorphToMany;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\Relation;

#[Table(name: 'morph_to_many_int_type')]
class MorphToManyTypeColumnNotString
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Varchar(length: 100)]
    public string $name = '';

    /**
     * @var Relation<PivotCategory>|null
     */
    #[MorphToMany(
        related: PivotCategory::class,
        typeColumn: 'labelable_type',
        idColumn: 'labelable_id',
        foreignKey: 'category_id',
        pivot: MorphToManyPivotIntTypeColumn::class,
    )]
    public ?Relation $labels = null;
}
