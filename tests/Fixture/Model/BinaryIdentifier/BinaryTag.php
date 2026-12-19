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

namespace Fixture\Model\BinaryIdentifier;

use Tuxxedo\Model\Attribute\Column\BinaryUlid;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Table;

#[Table(name: 'binary_tags')]
class BinaryTag
{
    #[BinaryUlid(primaryKey: true)]
    public ?string $id = null;

    #[Varchar(length: 255)]
    public string $label = '';
}
