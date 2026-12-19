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

namespace Tuxxedo\Model\Hydrator\Coercer;

use Tuxxedo\Database\Query\Binary\Binary;
use Tuxxedo\Database\Query\Binary\BinaryInterface;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Uuid\IdentifierInterface;

abstract class AbstractBinaryIdentifierCoercer implements BinaryCoercerInterface
{
    /**
     * @return class-string<IdentifierInterface>
     */
    abstract protected function identifier(): string;

    public function hydrate(
        string|int|float|bool $value,
    ): string {
        if (!\is_string($value) || \strlen($value) !== 16) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: 'a 16 byte string',
                actualType: \get_debug_type($value),
            );
        }

        $identifier = $this->identifier();

        return $identifier::fromBytes($value)->value;
    }

    public function dehydrate(
        mixed $value,
    ): BinaryInterface {
        if (!\is_string($value)) {
            throw ModelException::fromCoercionFailure(
                coercerClass: static::class,
                expectedType: 'string',
                actualType: \get_debug_type($value),
            );
        }

        $identifier = $this->identifier();

        return new Binary(
            bytes: $identifier::fromString($value)->toBytes(),
        );
    }
}
