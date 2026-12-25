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

namespace Tuxxedo\Model;

use Tuxxedo\Database\Query\Binary\BinaryInterface;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Order\OrderDirection;

/**
 * @template TModel of object
 *
 * @extends QueryableInterface<TModel>
 */
interface RelationInterface extends QueryableInterface
{
    /**
     * @var array<string, PendingRelationEntryInterface<TModel>>
     */
    public array $pendingAdds {
        get;
    }

    /**
     * @var array<string, PendingRelationEntryInterface<TModel>>
     */
    public array $pendingRemoves {
        get;
    }

    /**
     * @var array<string, PendingRelationEntryInterface<TModel>>|null
     */
    public ?array $pendingSync {
        get;
    }

    public ?RelationPivotInterface $pivot {
        get;
    }

    /**
     * @param TModel|\BackedEnum|array<string, int|string>|int|string $item
     * @param array<string, mixed> $pivot
     *
     * @throws ModelException
     */
    public function add(
        object|array|int|string $item,
        array $pivot = [],
    ): void;

    /**
     * @param TModel|\BackedEnum|array<string, int|string>|int|string $item
     *
     * @throws ModelException
     */
    public function remove(
        object|array|int|string $item,
    ): void;

    /**
     * @param iterable<TModel|\BackedEnum|array<string, int|string>|int|string> $items
     *
     * @throws ModelException
     */
    public function sync(
        iterable $items,
    ): void;

    /**
     * @param TModel|\BackedEnum|array<string, int|string>|int|string $item
     *
     * @throws ModelException
     */
    public function pivotFor(
        object|array|int|string $item,
    ): ?object;

    public function hasPendingChanges(): bool;

    public function clearPending(): void;

    /**
     * @throws ModelException
     */
    #[\NoDiscard]
    public function orderByPivot(
        string $column,
        OrderDirection|string $direction = OrderDirection::ASC,
    ): static;

    /**
     * @throws ModelException
     */
    #[\NoDiscard]
    public function wherePivot(
        string $column,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @throws ModelException
     */
    #[\NoDiscard]
    public function orWherePivot(
        string $column,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     *
     * @throws ModelException
     */
    #[\NoDiscard]
    public function wherePivotIn(
        string $column,
        array $values,
    ): static;

    /**
     * @param non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     *
     * @throws ModelException
     */
    #[\NoDiscard]
    public function wherePivotNotIn(
        string $column,
        array $values,
    ): static;

    /**
     * @throws ModelException
     */
    #[\NoDiscard]
    public function wherePivotNull(
        string $column,
    ): static;

    /**
     * @throws ModelException
     */
    #[\NoDiscard]
    public function wherePivotNotNull(
        string $column,
    ): static;
}
