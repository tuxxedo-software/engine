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
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;

interface RelationSubqueryInterface extends SelectStatementInterface
{
    /**
     * @param \Closure(RelationSubqueryInterface): void $callback
     */
    public function whereScoped(
        \Closure $callback,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     *
     * @throws ModelException
     */
    public function whereHas(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
        ConditionOperator|string $operator = ConditionOperator::GREATER_THAN_OR_EQUAL,
        int $count = 1,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     *
     * @throws ModelException
     */
    public function whereDoesntHave(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     *
     * @throws ModelException
     */
    public function orWhereHas(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
        ConditionOperator|string $operator = ConditionOperator::GREATER_THAN_OR_EQUAL,
        int $count = 1,
    ): static;

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     *
     * @throws ModelException
     */
    public function orWhereDoesntHave(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static;

    /**
     * @throws ModelException
     */
    public function wherePivot(
        string $column,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @throws ModelException
     */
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
    public function wherePivotIn(
        string $column,
        array $values,
    ): static;

    /**
     * @param non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     *
     * @throws ModelException
     */
    public function wherePivotNotIn(
        string $column,
        array $values,
    ): static;

    /**
     * @throws ModelException
     */
    public function wherePivotNull(
        string $column,
    ): static;

    /**
     * @throws ModelException
     */
    public function wherePivotNotNull(
        string $column,
    ): static;
}
