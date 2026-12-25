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

    public bool $boldHeader {
        get;
    }

    public bool $freezeHeader {
        get;
    }

    /**
     * @template TClassName of object
     * @param class-string<TClassName> $className
     * @param list<TabularColumnInterface>|null $columns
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
        ?array $columns = null,
    ): array;

    /**
     * @template TClassName of object
     * @param resource $stream
     * @param class-string<TClassName> $className
     * @param list<TabularColumnInterface>|null $columns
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
        ?array $columns = null,
    ): \Generator;

    /**
     * @param resource $stream
     * @param class-string $className
     * @param list<TabularColumnInterface>|null $columns
     * @return \Generator<int, TabularRowResultInterface>
     * @throws SerializerException
     * @throws ValidatorException
     */
    public function decodeResults(
        mixed $stream,
        string $className,
        string|int|null $sheet = null,
        ?string $range = null,
        ?array $columns = null,
    ): \Generator;

    /**
     * @param resource $stream
     * @return \Generator<int, list<string|null>>
     * @throws SerializerException
     */
    public function readStream(
        mixed $stream,
        string|int|null $sheet = null,
        ?string $range = null,
    ): \Generator;

    /**
     * @param iterable<object> $values
     * @param list<TabularColumnInterface>|null $columns
     * @throws SerializerException
     */
    public function encode(
        iterable $values,
        ?array $columns = null,
    ): string;

    /**
     * @param iterable<object> $values
     * @param list<TabularColumnInterface>|null $columns
     * @return \Generator<int, string>
     * @throws SerializerException
     */
    public function encodeStream(
        iterable $values,
        ?array $columns = null,
    ): \Generator;
}
