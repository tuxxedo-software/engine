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
use Tuxxedo\Model\Attribute\Relation\HasOne;
use Tuxxedo\Model\Attribute\Table;
use Tuxxedo\Model\Attribute\Unique;

#[Table(name: 'unique_key_keyless_sites')]
#[Unique('tenant_id', 'slug')]
class UniqueKeyKeylessSite
{
    #[Integer(name: 'tenant_id')]
    public int $tenantId = 0;

    #[Varchar(length: 64)]
    public string $slug = '';

    #[HasOne(
        related: UniqueKeyPage::class,
        foreignKey: [
            'slug' => 'site_slug',
            'tenant_id' => 'tenant_id',
        ],
        localKey: [
            'tenant_id',
            'slug',
        ],
    )]
    public ?UniqueKeyPage $homepage = null;
}
