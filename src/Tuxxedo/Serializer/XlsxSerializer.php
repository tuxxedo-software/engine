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
use Tuxxedo\Serializer\Xlsx\XlsxReader;
use Tuxxedo\Serializer\Xlsx\XlsxWriter;
use Tuxxedo\Serializer\Xlsx\ZipReader;
use Tuxxedo\Temporal\TimeZone;
use Tuxxedo\Validator\ValidatorInterface;

class XlsxSerializer extends AbstractSerializer implements XlsxSerializerInterface
{
    private readonly TabularMapper $tabular;
    private readonly XlsxWriter $writer;

    /**
     * @throws SerializerException
     */
    public function __construct(
        ?ValidatorInterface $validator = null,
        bool $skipUnknownKeys = true,
        bool $skipValidation = false,
        public readonly string $sheetName = 'Sheet1',
        public readonly bool $skipEmptyCells = false,
        public readonly XlsxErrorCells $errorCells = XlsxErrorCells::THROW,
        public readonly bool $boldHeader = true,
        public readonly bool $freezeHeader = true,
        ?MetaDataReaderInterface $metaData = null,
        ?TemporalConverter $temporalConverter = null,
    ) {
        if (\preg_match('/\A[^\[\]:*?\/\\\\]{1,31}\z/u', $sheetName) !== 1 || \str_starts_with($sheetName, "'") || \str_ends_with($sheetName, "'")) {
            throw SerializerException::fromXlsxSheetName($sheetName);
        }

        $temporalConverter ??= new TemporalConverter(
            timeZone: TimeZone::utc(),
        );

        parent::__construct(
            validator: $validator,
            skipUnknownKeys: $skipUnknownKeys,
            skipValidation: $skipValidation,
            metaData: $metaData,
            temporalConverter: $temporalConverter,
        );

        $this->tabular = new TabularMapper($this->metaData);
        $this->writer = new XlsxWriter(
            sheetName: $sheetName,
            timeZone: $temporalConverter->timeZone ?? TimeZone::fromDateTimeZone(new \DateTimeZone(\date_default_timezone_get())),
            boldHeader: $boldHeader,
            freezeHeader: $freezeHeader,
        );
    }

    /**
     * @return array{firstColumn: int, firstRow: int, lastColumn: int, lastRow: int}
     *
     * @throws SerializerException
     */
    private static function parseRange(
        string $range,
    ): array {
        if (\preg_match('/\A([A-Z]{1,3})([1-9][0-9]*):([A-Z]{1,3})([1-9][0-9]*)\z/', $range, $matches) !== 1) {
            throw SerializerException::fromXlsxRange($range);
        }

        $bounds = [
            'firstColumn' => XlsxReader::columnIndex($matches[1]),
            'firstRow' => (int) $matches[2],
            'lastColumn' => XlsxReader::columnIndex($matches[3]),
            'lastRow' => (int) $matches[4],
        ];

        if ($bounds['firstColumn'] > $bounds['lastColumn'] || $bounds['firstRow'] > $bounds['lastRow']) {
            throw SerializerException::fromXlsxRange($range);
        }

        return $bounds;
    }

    public function decode(
        string $xlsx,
        string $className,
        string|int|null $sheet = null,
        ?string $range = null,
        ?array $columns = null,
    ): array {
        $handle = \fopen('php://temp', 'r+');

        if ($handle === false) {
            throw SerializerException::fromXlsxTemporaryFile(); // @codeCoverageIgnore
        }

        try {
            \fwrite($handle, $xlsx);

            $data = \iterator_to_array(
                iterator: $this->records(
                    stream: $handle,
                    sheet: $sheet,
                    range: $range,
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
        string|int|null $sheet = null,
        ?string $range = null,
        ?array $columns = null,
    ): \Generator {
        $records = $this->records(
            stream: $stream,
            sheet: $sheet,
            range: $range,
            columns: $this->columnsFor(
                className: $className,
                columns: $columns,
            ),
        );

        $index = 0;

        foreach ($records as $row) {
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
        string|int|null $sheet = null,
        ?string $range = null,
        ?array $columns = null,
    ): \Generator {
        $records = $this->records(
            stream: $stream,
            sheet: $sheet,
            range: $range,
            columns: $this->columnsFor(
                className: $className,
                columns: $columns,
            ),
        );

        $index = 0;

        foreach ($records as $rowNumber => $row) {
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
        string|int|null $sheet = null,
        ?string $range = null,
    ): \Generator {
        $bounds = $range !== null
            ? self::parseRange($range)
            : null;

        $firstColumn = $bounds['firstColumn'] ?? 1;

        $rows = $this->sheetRows(
            stream: $stream,
            sheet: $sheet,
            bounds: $bounds,
        );

        foreach ($rows as $number => $cells) {
            $lastColumn = \max(\array_keys($cells));
            $fields = [];

            for ($column = $firstColumn; $column <= $lastColumn; $column++) {
                $fields[] = $cells[$column] ?? null;
            }

            yield $number => $fields;
        }
    }

    public function encode(
        iterable $values,
        ?array $columns = null,
    ): string {
        return \implode(
            '',
            \iterator_to_array(
                iterator: $this->encodeStream(
                    values: $values,
                    columns: $columns,
                ),
                preserve_keys: false,
            ),
        );
    }

    public function encodeStream(
        iterable $values,
        ?array $columns = null,
    ): \Generator {
        return $this->writer->write(
            $this->rows(
                values: $values,
                columns: $columns,
            ),
        );
    }

    protected function casting(): Casting
    {
        return Casting::LENIENT;
    }

    /**
     * @param iterable<object> $values
     * @param list<TabularColumnInterface>|null $columns
     * @return \Generator<int, string>
     *
     * @throws SerializerException
     */
    private function rows(
        iterable $values,
        ?array $columns,
    ): \Generator {
        $className = null;
        $selected = [];
        $number = 1;

        foreach ($values as $value) {
            $metaData = $this->metaData->read($value::class);

            if ($className === null) {
                $className = $value::class;
                $selected = $this->tabular->columns($metaData);

                if ($columns === null) {
                    yield $this->writer->header(\array_map(\strval(...), \array_keys($selected)));
                } else {
                    $selected = $this->tabular->select(
                        available: $selected,
                        columns: $columns,
                    );

                    yield $this->writer->header(
                        \array_map(
                            static fn (TabularColumnInterface $column): string => $column->header,
                            $columns,
                        ),
                    );
                }
            } elseif ($value::class !== $className) {
                throw SerializerException::fromXlsxMixedClasses(
                    expected: $className,
                    actual: $value::class,
                );
            }

            $number++;

            yield $this->writer->row(
                number: $number,
                columns: $selected,
                values: $this->tabular->flatten(
                    data: $this->extractObject($value),
                    metaData: $metaData,
                ),
            );
        }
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
     * @param resource $stream
     * @param array{firstColumn: int, firstRow: int, lastColumn: int, lastRow: int}|null $bounds
     * @return \Generator<int, non-empty-array<int, string>>
     *
     * @throws SerializerException
     */
    private function sheetRows(
        mixed $stream,
        string|int|null $sheet,
        ?array $bounds,
    ): \Generator {
        if (\is_int($sheet) && $sheet < 0) {
            throw SerializerException::fromXlsxSheetIndex($sheet);
        }

        $reader = new XlsxReader(
            zip: new ZipReader($stream),
            errorCells: $this->errorCells,
        );

        yield from $reader->rows(
            sheet: $sheet,
            firstRow: $bounds['firstRow'] ?? 1,
            firstColumn: $bounds['firstColumn'] ?? 1,
            lastRow: $bounds['lastRow'] ?? \PHP_INT_MAX,
            lastColumn: $bounds['lastColumn'] ?? \PHP_INT_MAX,
        );
    }

    /**
     * @param resource $stream
     * @param list<TabularColumnInterface>|null $columns
     * @return \Generator<int, array<mixed>>
     *
     * @throws SerializerException
     */
    private function records(
        mixed $stream,
        string|int|null $sheet,
        ?string $range,
        ?array $columns,
    ): \Generator {
        $bounds = $range !== null
            ? self::parseRange($range)
            : null;

        $firstRow = $bounds['firstRow'] ?? 1;
        $header = null;
        $keys = null;

        $rows = $this->sheetRows(
            stream: $stream,
            sheet: $sheet,
            bounds: $bounds,
        );

        foreach ($rows as $number => $cells) {
            if ($header === null) {
                if ($this->skipEmptyCells || $number === $firstRow) {
                    $header = $cells;

                    continue;
                }

                $header = [];
            }

            $fields = [];

            foreach (\array_keys($header) as $column) {
                $fields[] = $cells[$column] ?? null;
            }

            if (\array_filter($fields, static fn (?string $field): bool => $field !== null) === []) {
                continue;
            }

            $keys ??= $columns !== null
                ? $this->tabular->mapHeader(
                    header: \array_values($header),
                    columns: $columns,
                )
                : \array_values($header);

            yield $number => $this->tabular->unflatten(
                header: $keys,
                fields: $fields,
            );
        }
    }
}
