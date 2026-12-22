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

namespace Tuxxedo\Serializer;

use Tuxxedo\Validator\ValidationException;
use Tuxxedo\Validator\ValidatorException;

interface XlsxSerializerInterface
{
    public string $sheetName {
        get;
    }

    public bool $skipEmptyCells {
        get;
    }

    public XlsxErrorCells $errorCells {
        get;
    }

    /**
     * @template TClassName of object
     * @param class-string<TClassName> $className
     * @return list<TClassName>
     * @throws SerializerException
     * @throws ValidationException
     * @throws ValidatorException
     */
    public function decode(
        string $xlsx,
        string $className,
        string|int|null $sheet = null,
        ?string $range = null,
    ): array;

    /**
     * @template TClassName of object
     * @param resource $stream
     * @param class-string<TClassName> $className
     * @return \Generator<int, TClassName>
     * @throws SerializerException
     * @throws ValidationException
     * @throws ValidatorException
     */
    public function decodeStream(
        mixed $stream,
        string $className,
        string|int|null $sheet = null,
        ?string $range = null,
    ): \Generator;

    /**
     * @param iterable<object> $values
     * @throws SerializerException
     */
    public function encode(
        iterable $values,
    ): string;

    /**
     * @param iterable<object> $values
     * @return \Generator<int, string>
     * @throws SerializerException
     */
    public function encodeStream(
        iterable $values,
    ): \Generator;
}
