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

use Tuxxedo\Model\Attribute\Column\DateTime;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Text;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Temporal\InstantInterface;

#[Table(name: 'inferred_nullability')]
class InferredNullability
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[DateTime]
    public ?InstantInterface $revokedAt = null;

    #[Varchar(length: 32)]
    public string $label = '';

    #[Varchar(length: 32, nullable: false)]
    public ?string $code = null;

    #[Text(nullable: true)]
    public ?string $note = null;
}
