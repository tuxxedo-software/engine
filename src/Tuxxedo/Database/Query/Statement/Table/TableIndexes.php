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

namespace Tuxxedo\Database\Query\Statement\Table;

use Tuxxedo\Database\Query\Parser\StatementParserResultInterface;

readonly class TableIndexes implements TableIndexesInterface
{
    /**
     * @param list<string> $definitions
     * @param list<StatementParserResultInterface> $before
     * @param list<StatementParserResultInterface> $after
     */
    public function __construct(
        public array $definitions = [],
        public array $before = [],
        public array $after = [],
    ) {
    }
}
