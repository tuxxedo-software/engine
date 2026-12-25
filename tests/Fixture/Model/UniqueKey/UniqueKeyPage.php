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
use Tuxxedo\Model\Attribute\Relation\BelongsTo;
use Tuxxedo\Model\Attribute\Table;

#[Table(name: 'unique_key_pages')]
class UniqueKeyPage
{
    #[Integer(primaryKey: true, autoIncrement: true)]
    public ?int $id = null;

    #[Integer(name: 'tenant_id')]
    public int $tenantId = 0;

    #[Varchar(name: 'site_slug', length: 64)]
    public string $siteSlug = '';

    #[Varchar(length: 64)]
    public string $title = '';

    #[BelongsTo(
        related: UniqueKeySite::class,
        foreignKey: [
            'tenant_id',
            'site_slug',
        ],
        ownerKey: [
            'tenant_id',
            'slug',
        ],
    )]
    public ?UniqueKeySite $site = null;
}
