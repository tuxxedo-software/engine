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

namespace Tuxxedo\Model\Attribute\Column;

use Tuxxedo\Database\Query\Statement\Table\Column\ColumnInterface as TableColumnInterface;
use Tuxxedo\Database\Query\Statement\Table\CreateTableStatementInterface;
use Tuxxedo\Model\Behavior\BehaviorInterface;
use Tuxxedo\Model\Hydrator\Coercer\BinaryUuidCoercer;
use Tuxxedo\Model\Hydrator\Coercer\CoercerInterface;

#[\Attribute(flags: \Attribute::TARGET_PROPERTY)]
readonly class BinaryUuid extends Uuid
{
    /**
     * @param class-string<CoercerInterface>|null $coercer
     * @param class-string<BehaviorInterface>|null $behavior
     */
    public function __construct(
        UuidVersion $version = UuidVersion::ANY,
        ?string $name = null,
        ?string $coercer = BinaryUuidCoercer::class,
        ?string $behavior = null,
        ?bool $nullable = null,
        bool $primaryKey = false,
        bool $unique = false,
    ) {
        parent::__construct(
            version: $version,
            name: $name,
            coercer: $coercer,
            behavior: $behavior,
            nullable: $nullable,
            primaryKey: $primaryKey,
            unique: $unique,
        );
    }

    public function toColumnType(
        CreateTableStatementInterface $statement,
        string $columnName,
        bool $nullable,
    ): TableColumnInterface {
        return $statement->binary(
            name: $this->name ?? $columnName,
            length: 16,
            nullable: $nullable,
            primaryKey: $this->primaryKey,
            unique: $this->unique,
        );
    }
}
