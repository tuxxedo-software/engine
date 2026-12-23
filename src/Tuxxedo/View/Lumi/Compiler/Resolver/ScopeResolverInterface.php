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

namespace Tuxxedo\View\Lumi\Compiler\Resolver;

use Tuxxedo\View\Lumi\Compiler\CompilerException;
use Tuxxedo\View\Lumi\Parser\NodeStreamInterface;

interface ScopeResolverInterface
{
    /**
     * @throws CompilerException
     */
    public function resolve(
        NodeStreamInterface $stream,
    ): NodeStreamInterface;
}
