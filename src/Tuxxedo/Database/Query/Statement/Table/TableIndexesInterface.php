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

interface TableIndexesInterface
{
    /**
     * @var list<string>
     */
    public array $definitions {
        get;
    }

    /**
     * @var list<StatementParserResultInterface>
     */
    public array $before {
        get;
    }

    /**
     * @var list<StatementParserResultInterface>
     */
    public array $after {
        get;
    }
}
