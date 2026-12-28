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

namespace Tuxxedo\Database\Query\Statement;

use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Query\Binary\BinaryInterface;
use Tuxxedo\Database\Query\Statement\Condition\BetweenOperator;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Join\JoinConditionInterface;
use Tuxxedo\Database\SqlException;

interface WhereStatementInterface extends StatementInterface
{
    public function hasConstraints(): bool;
    public function hasConditionConstraints(): bool;
    public function hasJoinConstraints(): bool;

    /**
     * @param SubqueryRenderableInterface|BinaryInterface|non-empty-array<BinaryInterface|string|int|float|bool|null>|string|int|float|bool|null $value
     */
    public function where(
        string $column,
        SubqueryRenderableInterface|BinaryInterface|array|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param SubqueryRenderableInterface|BinaryInterface|non-empty-array<BinaryInterface|string|int|float|bool|null>|string|int|float|bool|null $value
     */
    public function orWhere(
        string $column,
        SubqueryRenderableInterface|BinaryInterface|array|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    public function orWhereNull(
        string $column,
    ): static;

    public function orWhereNotNull(
        string $column,
    ): static;

    public function whereNull(
        string $column,
    ): static;

    public function whereNotNull(
        string $column,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     */
    public function whereIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     */
    public function whereNotIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     */
    public function orWhereIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param SubqueryRenderableInterface|non-empty-array<BinaryInterface|string|int|float|bool|null> $values
     */
    public function orWhereNotIn(
        string $column,
        SubqueryRenderableInterface|array $values,
    ): static;

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     *
     * @throws SqlException
     */
    public function innerJoin(
        SubqueryRenderableInterface|string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static;

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     *
     * @throws SqlException
     */
    public function leftJoin(
        SubqueryRenderableInterface|string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static;

    /**
     * @param (\Closure(JoinConditionInterface): void)|null $on
     *
     * @throws SqlException
     */
    public function rightJoin(
        SubqueryRenderableInterface|string $table,
        ?string $first = null,
        ?string $second = null,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
        ?string $alias = null,
        ?\Closure $on = null,
    ): static;

    /**
     * @throws SqlException
     */
    public function crossJoin(
        SubqueryRenderableInterface|string $table,
        ?string $alias = null,
    ): static;

    public function whereColumnStartsWith(
        string $column,
        string $prefixColumn,
    ): static;

    public function orWhereColumnStartsWith(
        string $column,
        string $prefixColumn,
    ): static;

    public function whereStartsWith(
        string $column,
        string $prefix,
    ): static;

    public function orWhereStartsWith(
        string $column,
        string $prefix,
    ): static;

    public function whereContains(
        string $column,
        string $search,
    ): static;

    public function orWhereContains(
        string $column,
        string $search,
    ): static;

    public function whereEndsWith(
        string $column,
        string $suffix,
    ): static;

    public function orWhereEndsWith(
        string $column,
        string $suffix,
    ): static;

    /**
     * @throws SqlException
     */
    public function whereMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    /**
     * @throws SqlException
     */
    public function whereNotMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    /**
     * @throws SqlException
     */
    public function orWhereMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    /**
     * @throws SqlException
     */
    public function orWhereNotMatches(
        string $column,
        string $pattern,
        string $wildcard = '*',
        string $single = '?',
    ): static;

    public function whereBetween(
        string $column,
        BinaryInterface|string|int|float|bool $from,
        BinaryInterface|string|int|float|bool $to,
        BetweenOperator|string $operator = BetweenOperator::BETWEEN,
    ): static;

    public function whereNotBetween(
        string $column,
        BinaryInterface|string|int|float|bool $from,
        BinaryInterface|string|int|float|bool $to,
    ): static;

    public function orWhereBetween(
        string $column,
        BinaryInterface|string|int|float|bool $from,
        BinaryInterface|string|int|float|bool $to,
        BetweenOperator|string $operator = BetweenOperator::BETWEEN,
    ): static;

    public function orWhereNotBetween(
        string $column,
        BinaryInterface|string|int|float|bool $from,
        BinaryInterface|string|int|float|bool $to,
    ): static;

    public function whereColumn(
        string $column,
        string $other,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    public function orWhereColumn(
        string $column,
        string $other,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @param array<string, BinaryInterface|string|int|float|bool|null> $bindings
     */
    public function whereRaw(
        string $sql,
        array $bindings = [],
    ): static;

    public function whereLike(
        string $column,
        string $pattern,
    ): static;

    public function whereNotLike(
        string $column,
        string $pattern,
    ): static;

    public function orWhereLike(
        string $column,
        string $pattern,
    ): static;

    public function orWhereNotLike(
        string $column,
        string $pattern,
    ): static;

    /**
     * @param non-empty-list<string> $columns
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    public function whereFullText(
        array $columns,
        string $search,
    ): static;

    /**
     * @param non-empty-list<string> $columns
     *
     * @throws DatabaseException
     * @throws SqlException
     */
    public function orWhereFullText(
        array $columns,
        string $search,
    ): static;

    /**
     * @throws SqlException
     */
    public function whereSubquery(
        SubqueryRenderableInterface $subquery,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    /**
     * @throws SqlException
     */
    public function orWhereSubquery(
        SubqueryRenderableInterface $subquery,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static;

    public function whereExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    public function whereNotExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    public function orWhereExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    public function orWhereNotExists(
        SubqueryRenderableInterface $subquery,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function whereGroup(
        \Closure $callback,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function orWhereGroup(
        \Closure $callback,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function whereNot(
        \Closure $callback,
    ): static;

    /**
     * @param \Closure(WhereStatementInterface): void $callback
     */
    public function orWhereNot(
        \Closure $callback,
    ): static;
}
