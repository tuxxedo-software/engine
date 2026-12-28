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
use Tuxxedo\Model\Attribute\ColumnInterface;
use Tuxxedo\Model\Attribute\ColumnNullableInterface;
use Tuxxedo\Model\Behavior\BehaviorInterface;
use Tuxxedo\Model\Hydrator\Coercer\CoercerInterface;
use Tuxxedo\Validator\Rule\Integer\IntegerRule;
use Tuxxedo\Validator\Rule\Range\RangeRule;
use Tuxxedo\Validator\RuleProviderInterface;

#[\Attribute(flags: \Attribute::TARGET_PROPERTY)]
readonly class SmallInteger implements ColumnInterface, ColumnNullableInterface, RuleProviderInterface
{
    /**
     * @var array<string, mixed>
     */
    public array $coercerArguments;

    /**
     * @param class-string<CoercerInterface>|null $coercer
     * @param class-string<BehaviorInterface>|null $behavior
     */
    public function __construct(
        public ?string $name = null,
        public ?string $coercer = null,
        public ?string $behavior = null,
        public ?bool $nullable = null,
        public bool $primaryKey = false,
        public bool $autoIncrement = false,
        public bool $unique = false,
        public ?int $default = null,
        public bool $unsigned = false,
    ) {
        $this->coercerArguments = [];
    }

    public function toRules(): iterable
    {
        yield new IntegerRule(
            strict: true,
        );

        yield new RangeRule(
            min: $this->unsigned
                ? 0
                : -32768,
            max: $this->unsigned
                ? 65535
                : 32767,
        );
    }

    public function toColumnType(
        CreateTableStatementInterface $statement,
        string $columnName,
        bool $nullable,
    ): TableColumnInterface {
        return $statement->smallInteger(
            name: $this->name ?? $columnName,
            nullable: $nullable,
            primaryKey: $this->primaryKey,
            autoIncrement: $this->autoIncrement,
            unique: $this->unique,
            default: $this->default,
            unsigned: $this->unsigned,
        );
    }
}
