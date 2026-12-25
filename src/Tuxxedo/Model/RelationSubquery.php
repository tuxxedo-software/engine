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

use Tuxxedo\Database\Driver\ConnectionInterface;
use Tuxxedo\Database\Query\Binary\BinaryInterface;
use Tuxxedo\Database\Query\Statement\Condition\ConditionConjunction;
use Tuxxedo\Database\Query\Statement\Condition\ConditionOperator;
use Tuxxedo\Database\Query\Statement\Condition\GroupCondition;
use Tuxxedo\Database\Query\Statement\SelectStatement;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;

class RelationSubquery extends SelectStatement implements RelationSubqueryInterface
{
    /**
     * @var (\Closure(string, (\Closure(RelationSubqueryInterface): void)|null, bool): SelectStatementInterface)|null
     */
    private ?\Closure $existsFactory = null;

    /**
     * @var (\Closure(string, (\Closure(RelationSubqueryInterface): void)|null, bool): SelectStatementInterface)|null
     */
    private ?\Closure $countFactory = null;

    private ?string $pivotQualifier = null;

    /**
     * @param \Closure(string, (\Closure(RelationSubqueryInterface): void)|null, bool): SelectStatementInterface $existsFactory
     * @param \Closure(string, (\Closure(RelationSubqueryInterface): void)|null, bool): SelectStatementInterface $countFactory
     */
    public static function createForRelation(
        string $table,
        ConnectionInterface $connection,
        \Closure $existsFactory,
        \Closure $countFactory,
        ?string $pivotQualifier = null,
    ): static {
        $subquery = new static(
            table: $table,
            connection: $connection,
        );

        $subquery->existsFactory = $existsFactory;
        $subquery->countFactory = $countFactory;
        $subquery->pivotQualifier = $pivotQualifier;

        return $subquery;
    }

    public function whereHas(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
        ConditionOperator|string $operator = ConditionOperator::GREATER_THAN_OR_EQUAL,
        int $count = 1,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        if ($operator === ConditionOperator::GREATER_THAN_OR_EQUAL && $count === 1) {
            return $this->whereExists(
                $this->buildExistsSubquery(
                    relationName: $relationName,
                    callback: $callback,
                    includeDeleted: $includeDeleted,
                ),
            );
        }

        return $this->whereSubquery(
            subquery: $this->buildCountSubquery(
                relationName: $relationName,
                callback: $callback,
                includeDeleted: $includeDeleted,
            ),
            value: $count,
            operator: $operator,
        );
    }

    public function whereDoesntHave(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static {
        return $this->whereNotExists(
            $this->buildExistsSubquery(
                relationName: $relationName,
                callback: $callback,
                includeDeleted: $includeDeleted,
            ),
        );
    }

    public function whereScoped(
        \Closure $callback,
    ): static {
        $offset = \sizeof($this->conditions);

        $callback($this);

        if ($offset === 0 || \sizeof($this->conditions) === $offset) {
            return $this;
        }

        $this->conditions = [
            ...\array_slice($this->conditions, 0, $offset),
            new GroupCondition(
                conjunction: ConditionConjunction::AND,
                negated: false,
                conditions: \array_slice($this->conditions, $offset),
            ),
        ];

        return $this;
    }

    public function orWhereHas(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
        ConditionOperator|string $operator = ConditionOperator::GREATER_THAN_OR_EQUAL,
        int $count = 1,
    ): static {
        if (\is_string($operator)) {
            $operator = ConditionOperator::fromInput($operator);
        }

        if ($operator === ConditionOperator::GREATER_THAN_OR_EQUAL && $count === 1) {
            return $this->orWhereExists(
                $this->buildExistsSubquery(
                    relationName: $relationName,
                    callback: $callback,
                    includeDeleted: $includeDeleted,
                ),
            );
        }

        return $this->orWhereSubquery(
            subquery: $this->buildCountSubquery(
                relationName: $relationName,
                callback: $callback,
                includeDeleted: $includeDeleted,
            ),
            value: $count,
            operator: $operator,
        );
    }

    public function orWhereDoesntHave(
        string $relationName,
        ?\Closure $callback = null,
        bool $includeDeleted = false,
    ): static {
        return $this->orWhereNotExists(
            $this->buildExistsSubquery(
                relationName: $relationName,
                callback: $callback,
                includeDeleted: $includeDeleted,
            ),
        );
    }

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     *
     * @throws ModelException
     */
    private function buildExistsSubquery(
        string $relationName,
        ?\Closure $callback,
        bool $includeDeleted,
    ): SelectStatementInterface {
        if ($this->existsFactory === null) {
            throw ModelException::fromChainMethodRequiresModelContext(
                method: 'whereHas',
            );
        }

        return ($this->existsFactory)($relationName, $callback, $includeDeleted);
    }

    /**
     * @param (\Closure(RelationSubqueryInterface): void)|null $callback
     */
    private function buildCountSubquery(
        string $relationName,
        ?\Closure $callback,
        bool $includeDeleted,
    ): SelectStatementInterface {
        if ($this->countFactory === null) {
            throw ModelException::fromChainMethodRequiresModelContext(
                method: 'whereHas',
            );
        }

        return ($this->countFactory)($relationName, $callback, $includeDeleted);
    }

    public function wherePivot(
        string $column,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        return $this->where(
            column: $this->pivotColumn(
                column: $column,
                operation: 'wherePivot()',
            ),
            value: $value,
            operator: $operator,
        );
    }

    public function orWherePivot(
        string $column,
        BinaryInterface|string|int|float|bool|null $value,
        ConditionOperator|string $operator = ConditionOperator::EQUALS,
    ): static {
        return $this->orWhere(
            column: $this->pivotColumn(
                column: $column,
                operation: 'orWherePivot()',
            ),
            value: $value,
            operator: $operator,
        );
    }

    public function wherePivotIn(
        string $column,
        array $values,
    ): static {
        return $this->whereIn(
            column: $this->pivotColumn(
                column: $column,
                operation: 'wherePivotIn()',
            ),
            values: $values,
        );
    }

    public function wherePivotNotIn(
        string $column,
        array $values,
    ): static {
        return $this->whereNotIn(
            column: $this->pivotColumn(
                column: $column,
                operation: 'wherePivotNotIn()',
            ),
            values: $values,
        );
    }

    public function wherePivotNull(
        string $column,
    ): static {
        return $this->whereNull(
            column: $this->pivotColumn(
                column: $column,
                operation: 'wherePivotNull()',
            ),
        );
    }

    public function wherePivotNotNull(
        string $column,
    ): static {
        return $this->whereNotNull(
            column: $this->pivotColumn(
                column: $column,
                operation: 'wherePivotNotNull()',
            ),
        );
    }

    /**
     * @throws ModelException
     */
    private function pivotColumn(
        string $column,
        string $operation,
    ): string {
        if ($this->pivotQualifier === null) {
            throw ModelException::fromRelationSubqueryRequiresPivot(
                operation: $operation,
            );
        }

        return $this->pivotQualifier . '.' . $column;
    }
}
