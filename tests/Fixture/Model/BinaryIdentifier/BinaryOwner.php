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

use Tuxxedo\Model\Attribute\Column\BinaryUuid;
use Tuxxedo\Model\Attribute\Column\UuidVersion;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Relation\BelongsToMany;
use Tuxxedo\Model\Attribute\Relation\HasMany;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\CascadeAction;
use Tuxxedo\Model\Relation;

#[Table(name: 'binary_owners')]
class BinaryOwner
{
    #[BinaryUuid(version: UuidVersion::V7, primaryKey: true)]
    public ?string $id = null;

    #[Varchar(length: 255)]
    public string $label = '';

    /**
     * @var Relation<BinaryChild>|null
     */
    #[HasMany(
        related: BinaryChild::class,
        foreignKey: 'owner_id',
        onSave: CascadeAction::CASCADE,
        onDelete: CascadeAction::CASCADE,
    )]
    public ?Relation $children = null;

    /**
     * @var Relation<BinaryTag>|null
     */
    #[BelongsToMany(
        related: BinaryTag::class,
        table: 'binary_owner_tag',
        localKey: 'owner_id',
        foreignKey: 'tag_id',
    )]
    public ?Relation $tags = null;
}
