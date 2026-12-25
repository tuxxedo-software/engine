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

namespace Fixture\Model\UniqueKey;

use Tuxxedo\Model\Attribute\Column\Integer;
use Tuxxedo\Model\Attribute\Column\Varchar;
use Tuxxedo\Model\Attribute\Relation\HasMany;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\Attribute\Unique;
use Tuxxedo\Model\Relation;

#[Table(name: 'unique_key_sites')]
#[Unique('tenant_id', 'slug')]
class UniqueKeySite
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'tenant_id')]
    public int $tenantId = 0;

    #[Varchar(length: 64)]
    public string $slug = '';

    #[Varchar(length: 64)]
    public string $name = '';

    /**
     * @var Relation<UniqueKeyPage>|null
     */
    #[HasMany(
        related: UniqueKeyPage::class,
        foreignKey: [
            'tenant_id',
            'site_slug',
        ],
        localKey: [
            'tenant_id',
            'slug',
        ],
    )]
    public ?Relation $pages = null;
}
