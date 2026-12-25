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

use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Table;

#[Table(name: 'morph_to_many_int_type_pivots')]
class MorphToManyPivotIntTypeColumn
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'labelable_type')]
    public int $labelableType = 0;

    #[Integer(name: 'labelable_id')]
    public int $labelableId = 0;

    #[Integer(name: 'category_id')]
    public int $categoryId = 0;
}
