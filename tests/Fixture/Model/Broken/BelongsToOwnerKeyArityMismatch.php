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

use Fixture\Model\UniqueKey\UniqueKeySite;
use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Relation\BelongsTo;
use Tuxxedo\Model\Attribute\Table;

#[Table(name: 'belongs_to_owner_key_arity_mismatch')]
class BelongsToOwnerKeyArityMismatch
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'tenant_id')]
    public int $tenantId = 0;

    #[BelongsTo(
        related: UniqueKeySite::class,
        foreignKey: 'tenant_id',
        ownerKey: [
            'tenant_id',
            'slug',
        ],
    )]
    public ?UniqueKeySite $site = null;
}
