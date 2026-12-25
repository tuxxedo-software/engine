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

use Tuxxedo\Serializer\Converter\TemporalConverter;
use Tuxxedo\Serializer\MetaData\MetaDataReaderInterface;
use Tuxxedo\Validator\ValidatorInterface;

class CsvSerializer extends AbstractSerializer implements CsvSerializerInterface
{
    private const string BOM = "\xEF\xBB\xBF";

    private readonly TabularMapper $tabular;

    /**
     * @throws SerializerException
     */
    public function __construct(
        ?ValidatorInterface $validator = null,
        bool $skipUnknownKeys = true,
        bool $skipValidation = false,
        public readonly string $separator = ',',
        public readonly string $enclosure = '"',
        public readonly bool $bom = false,
        ?MetaDataReaderInterface $metaData = null,
        ?TemporalConverter $temporalConverter = null,
    ) {
        if (\strlen($separator) !== 1) {
            throw SerializerException::fromCsvCharacter(
                option: 'separator',
                value: $separator,
            );
        }

        if (\strlen($enclosure) !== 1) {
            throw SerializerException::fromCsvCharacter(
                option: 'enclosure',
                value: $enclosure,
            );
        }

        parent::__construct(
            validator: $validator,
            skipUnknownKeys: $skipUnknownKeys,
            skipValidation: $skipValidation,
            metaData: $metaData,
            temporalConverter: $temporalConverter,
        );

        $this->tabular = new TabularMapper($this->metaData);
    }

    public function decode(
        string $csv,
        string $className,
        ?array $columns = null,
    ): array {
        if (\str_starts_with($csv, self::BOM)) {
            $csv = \substr($csv, \strlen(self::BOM));
        }

        $handle = $this->buffer();

        try {
            \fwrite($handle, $csv);
            \rewind($handle);

            $data = \iterator_to_array(
                iterator: $this->rows(
                    handle: $handle,
                    columns: $this->columnsFor(
                        className: $className,
                        columns: $columns,
                    ),
                ),
                preserve_keys: false,
            );
        } finally {
            \fclose($handle);
        }

        return $this->hydrateList($data, $className);
    }

    public function decodeStream(
        mixed $stream,
        string $className,
        ?array $columns = null,
    ): \Generator {
        $rows = $this->rows(
            handle: $stream,
            columns: $this->columnsFor(
                className: $className,
                columns: $columns,
            ),
        );

        $index = 0;

        foreach ($rows as $row) {
            yield $index => $this->hydrateObject(
                data: $row,
                className: $className,
                path: (string) $index,
            );

            $index++;
        }
    }

    public function decodeResults(
        mixed $stream,
        string $className,
        ?array $columns = null,
    ): \Generator {
        $rows = $this->rows(
            handle: $stream,
            columns: $this->columnsFor(
                className: $className,
                columns: $columns,
            ),
        );

        $index = 0;

        foreach ($rows as $rowNumber => $row) {
            yield $index => $this->hydrateRow(
                data: $row,
                className: $className,
                rowNumber: $rowNumber,
            );

            $index++;
        }
    }

    public function readStream(
        mixed $stream,
    ): \Generator {
        $rowNumber = 0;
        $first = true;

        while (($fields = $this->readRow($stream)) !== null) {
            $rowNumber++;

            if ($fields === [null]) {
                continue;
            }

            if ($first) {
                $fields = $this->stripBom($fields);
                $first = false;
            }

            yield $rowNumber => $fields;
        }
    }

    public function encode(
        iterable $values,
        ?array $columns = null,
    ): string {
        $rows = [];
        $available = [];
        $classes = [];

        foreach ($values as $value) {
            $metaData = $this->metaData->read($value::class);

            if (!isset($classes[$value::class])) {
                $classes[$value::class] = true;
                $available += $this->tabular->columns($metaData);
            }

            $rows[] = $this->tabular->flatten(
                data: $this->extractObject($value),
                metaData: $metaData,
            );
        }

        if (\sizeof($rows) === 0) {
            return '';
        }

        $keys = \array_map(\strval(...), \array_keys($available));
        $header = $keys;

        if ($columns !== null) {
            $keys = \array_map(
                \strval(...),
                \array_keys(
                    $this->tabular->select(
                        available: $available,
                        columns: $columns,
                    ),
                ),
            );

            $header = \array_map(
                static fn (TabularColumnInterface $column): string => $column->header,
                $columns,
            );
        }

        $handle = $this->buffer();

        try {
            $this->writeRow($handle, $header);

            foreach ($rows as $row) {
                $cells = [];

                foreach ($keys as $column) {
                    $cells[] = self::cell($row[$column] ?? null);
                }

                $this->writeRow($handle, $cells);
            }

            \rewind($handle);

            $csv = (string) \stream_get_contents($handle);

            return $this->bom
                ? self::BOM . $csv
                : $csv;
        } finally {
            \fclose($handle);
        }
    }

    protected function casting(): Casting
    {
        return Casting::LENIENT;
    }

    /**
     * @return resource
     *
     * @throws SerializerException
     */
    private function buffer(): mixed
    {
        $handle = \fopen('php://memory', 'r+');

        if ($handle === false) {
            throw SerializerException::fromCsvBuffer(); // @codeCoverageIgnore
        }

        return $handle;
    }

    /**
     * @param class-string $className
     * @param list<TabularColumnInterface>|null $columns
     * @return list<TabularColumnInterface>|null
     *
     * @throws SerializerException
     */
    private function columnsFor(
        string $className,
        ?array $columns,
    ): ?array {
        if ($columns !== null) {
            $this->tabular->select(
                available: $this->tabular->columns($this->metaData->read($className)),
                columns: $columns,
            );
        }

        return $columns;
    }

    /**
     * @param resource $handle
     * @param list<TabularColumnInterface>|null $columns
     * @return \Generator<int, array<mixed>>
     *
     * @throws SerializerInputException
     */
    private function rows(
        mixed $handle,
        ?array $columns,
    ): \Generator {
        $header = null;
        $index = 0;

        foreach ($this->readStream($handle) as $rowNumber => $fields) {
            if ($header === null) {
                $header = $columns !== null
                    ? $this->tabular->mapHeader(
                        header: $fields,
                        columns: $columns,
                    )
                    : $fields;

                continue;
            }

            if (\sizeof($fields) !== \sizeof($header)) {
                throw SerializerInputException::fromCsvColumnCount(
                    row: $index,
                    expected: \sizeof($header),
                    actual: \sizeof($fields),
                );
            }

            $index++;

            yield $rowNumber => $this->tabular->unflatten(
                header: $header,
                fields: $fields,
            );
        }
    }

    /**
     * @param list<string|null> $header
     * @return list<string|null>
     */
    private function stripBom(
        array $header,
    ): array {
        $first = $header[0] ?? null;

        if ($first === null || !\str_starts_with($first, self::BOM)) {
            return $header;
        }

        $first = \substr($first, \strlen(self::BOM));

        if (
            \strlen($first) >= 2 &&
            \str_starts_with($first, $this->enclosure) &&
            \str_ends_with($first, $this->enclosure)
        ) {
            $first = \str_replace(
                $this->enclosure . $this->enclosure,
                $this->enclosure,
                \substr($first, 1, -1),
            );
        }

        $header[0] = $first;

        return $header;
    }

    /**
     * @param resource $handle
     * @return list<string|null>|null
     */
    private function readRow(
        mixed $handle,
    ): ?array {
        $fields = \fgetcsv(
            stream: $handle,
            separator: $this->separator,
            enclosure: $this->enclosure,
            escape: '',
        );

        return $fields === false
            ? null
            : $fields;
    }

    /**
     * @param resource $handle
     * @param list<string> $cells
     */
    private function writeRow(
        mixed $handle,
        array $cells,
    ): void {
        \fputcsv(
            stream: $handle,
            fields: $cells,
            separator: $this->separator,
            enclosure: $this->enclosure,
            escape: '',
            eol: "\n",
        );
    }

    /**
     * @throws SerializerException
     */
    private static function cell(
        mixed $value,
    ): string {
        return match (true) {
            $value === null => '',
            $value === true => '1',
            $value === false => '0',
            \is_int($value), \is_float($value), \is_string($value) => (string) $value,
            default => throw SerializerException::fromInvalidValue('a scalar CSV cell'),
        };
    }
}
