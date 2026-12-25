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

namespace Tuxxedo\Serializer\Xlsx;

use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Serializer\SerializerInputException;
use Tuxxedo\Serializer\XlsxErrorCells;

class XlsxReader
{
    private const array RELATIONSHIP_NAMESPACES = [
        'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
        'http://purl.oclc.org/ooxml/officeDocument/relationships',
    ];

    public function __construct(
        private readonly ZipReader $zip,
        private readonly XlsxErrorCells $errorCells,
    ) {
    }

    /**
     * @return \Generator<int, non-empty-array<int, string>>
     *
     * @throws SerializerException
     * @throws SerializerInputException
     */
    public function rows(
        string|int|null $sheet,
        int $firstRow = 1,
        int $firstColumn = 1,
        int $lastRow = \PHP_INT_MAX,
        int $lastColumn = \PHP_INT_MAX,
    ): \Generator {
        $workbookPath = $this->relationshipTarget(
            source: '',
            type: 'officeDocument',
        ) ?? throw SerializerInputException::fromXlsxMissingPart('xl/workbook.xml');

        $sheets = [];
        $date1904 = false;

        foreach (self::elements($this->zip->contents($workbookPath)) as $element) {
            if ($element->localName === 'workbookPr') {
                $date1904 = \in_array($element->getAttribute('date1904'), ['1', 'true'], true);

                continue;
            }

            if ($element->localName === 'sheet') {
                $sheets[] = [
                    'name' => (string) $element->getAttribute('name'),
                    'id' => self::relationshipId($element),
                ];
            }
        }

        $selected = null;

        foreach ($sheets as $index => $candidate) {
            if ($sheet === null || $sheet === $index || $sheet === $candidate['name']) {
                $selected = $candidate;

                break;
            }
        }

        if ($selected === null) {
            throw SerializerInputException::fromXlsxUnknownSheet($sheet ?? 0);
        }

        $relationships = $this->relationships($workbookPath);
        $sheetPath = $relationships['ids'][$selected['id']] ?? throw SerializerInputException::fromXlsxMissingPart($selected['name']);
        $sharedStringsPath = $relationships['types']['sharedStrings'] ?? null;
        $stylesPath = $relationships['types']['styles'] ?? null;

        $sharedStrings = $sharedStringsPath !== null
            ? $this->sharedStrings($sharedStringsPath)
            : [];

        $styles = $stylesPath !== null
            ? $this->styles($stylesPath)
            : [];

        $file = \tempnam(\sys_get_temp_dir(), 'tuxxedo-xlsx-');

        if ($file === false) {
            throw SerializerException::fromXlsxTemporaryFile(); // @codeCoverageIgnore
        }

        try {
            $handle = \fopen($file, 'wb');

            if ($handle === false) {
                throw SerializerException::fromXlsxTemporaryFile(); // @codeCoverageIgnore
            }

            try {
                $this->zip->extract(
                    name: $sheetPath,
                    target: $handle,
                );
            } finally {
                \fclose($handle);
            }

            yield from $this->sheetRows(
                reader: \XMLReader::fromUri(
                    uri: $file,
                    flags: \LIBXML_NONET,
                ),
                sharedStrings: $sharedStrings,
                styles: $styles,
                date1904: $date1904,
                firstRow: $firstRow,
                firstColumn: $firstColumn,
                lastRow: $lastRow,
                lastColumn: $lastColumn,
            );
        } finally {
            @\unlink($file);
        }
    }

    /**
     * @param list<string> $sharedStrings
     * @param array<int, string|null> $styles
     * @return \Generator<int, non-empty-array<int, string>>
     *
     * @throws SerializerInputException
     */
    private function sheetRows(
        \XMLReader $reader,
        array $sharedStrings,
        array $styles,
        bool $date1904,
        int $firstRow,
        int $firstColumn,
        int $lastRow,
        int $lastColumn,
    ): \Generator {
        $rowNumber = 0;
        $column = 0;
        $cells = [];
        $cell = null;
        $phoneticDepth = null;

        foreach (self::read($reader) as $element) {
            if ($phoneticDepth !== null && $element->depth > $phoneticDepth) {
                continue;
            }

            $phoneticDepth = null;
            $name = $element->localName;

            if ($name === 'row') {
                if ($cell !== null) {
                    $cells = $this->store($cells, $cell, $sharedStrings, $styles, $date1904);
                    $cell = null;
                }

                if ($cells !== []) {
                    yield $rowNumber => $cells;
                }

                $reference = $element->getAttribute('r');
                $rowNumber = $reference !== null && \ctype_digit($reference)
                    ? (int) $reference
                    : $rowNumber + 1;

                if ($rowNumber > $lastRow) {
                    return;
                }

                $column = 0;
                $cells = [];

                continue;
            }

            if ($name === 'c') {
                if ($cell !== null) {
                    $cells = $this->store($cells, $cell, $sharedStrings, $styles, $date1904);
                }

                $reference = $element->getAttribute('r');
                $column = $reference !== null && \preg_match('/\A([A-Z]{1,3})[0-9]*\z/', $reference, $matches) === 1
                    ? self::columnIndex($matches[1])
                    : $column + 1;

                if ($rowNumber < $firstRow || $column < $firstColumn || $column > $lastColumn) {
                    $cell = null;

                    continue;
                }

                $cell = [
                    'reference' => XlsxWriter::column($column) . $rowNumber,
                    'column' => $column,
                    'type' => $element->getAttribute('t') ?? 'n',
                    'style' => (int) $element->getAttribute('s'),
                    'value' => null,
                ];

                continue;
            }

            if ($cell === null) {
                continue;
            }

            if ($name === 'v') {
                $cell['value'] = $element->readString();

                continue;
            }

            if ($name === 'is') {
                $cell['value'] = '';

                continue;
            }

            if ($name === 'rPh') {
                $phoneticDepth = $element->depth;

                continue;
            }

            if ($name === 't' && $cell['value'] !== null) {
                $cell['value'] .= $element->readString();
            }
        }

        if ($cell !== null) {
            $cells = $this->store($cells, $cell, $sharedStrings, $styles, $date1904);
        }

        if ($cells !== []) {
            yield $rowNumber => $cells;
        }
    }

    /**
     * @param array<int, string> $cells
     * @param array{reference: string, column: int, type: string, style: int, value: string|null} $cell
     * @param list<string> $sharedStrings
     * @param array<int, string|null> $styles
     * @return array<int, string>
     *
     * @throws SerializerInputException
     */
    private function store(
        array $cells,
        array $cell,
        array $sharedStrings,
        array $styles,
        bool $date1904,
    ): array {
        $value = $this->value($cell, $sharedStrings, $styles, $date1904);

        if ($value !== null && $value !== '') {
            $cells[$cell['column']] = $value;
        }

        return $cells;
    }

    /**
     * @param array{reference: string, column: int, type: string, style: int, value: string|null} $cell
     * @param list<string> $sharedStrings
     * @param array<int, string|null> $styles
     *
     * @throws SerializerInputException
     */
    private function value(
        array $cell,
        array $sharedStrings,
        array $styles,
        bool $date1904,
    ): ?string {
        $value = $cell['value'];
        $type = $cell['type'];

        if ($value === null) {
            return null;
        }

        if ($type === 's') {
            return $sharedStrings[(int) $value] ?? throw SerializerInputException::fromXlsxSharedString($cell['reference']);
        }

        if ($type === 'inlineStr' || $type === 'str') {
            return self::unescape($value);
        }

        if ($type === 'b') {
            return $value === '1'
                ? '1'
                : '0';
        }

        if ($type === 'e') {
            if ($this->errorCells === XlsxErrorCells::THROW) {
                throw SerializerInputException::fromXlsxErrorCell(
                    cell: $cell['reference'],
                    error: $value,
                );
            }

            return null;
        }

        $kind = $styles[$cell['style']] ?? null;

        if ($type !== 'd' && $kind !== null && \is_numeric($value)) {
            return XlsxDates::fromSerial(
                serial: (float) $value,
                kind: $kind,
                date1904: $date1904,
            );
        }

        return $value;
    }

    /**
     * @return list<string>
     *
     * @throws SerializerException
     * @throws SerializerInputException
     */
    private function sharedStrings(
        string $path,
    ): array {
        $strings = [];
        $string = null;
        $phoneticDepth = null;

        foreach (self::elements($this->zip->contents($path)) as $element) {
            if ($phoneticDepth !== null && $element->depth > $phoneticDepth) {
                continue;
            }

            $phoneticDepth = null;
            $name = $element->localName;

            if ($name === 'si') {
                if ($string !== null) {
                    $strings[] = self::unescape($string);
                }

                $string = '';

                continue;
            }

            if ($name === 'rPh') {
                $phoneticDepth = $element->depth;

                continue;
            }

            if ($name === 't' && $string !== null) {
                $string .= $element->readString();
            }
        }

        if ($string !== null) {
            $strings[] = self::unescape($string);
        }

        return $strings;
    }

    /**
     * @return array<int, string|null>
     *
     * @throws SerializerException
     * @throws SerializerInputException
     */
    private function styles(
        string $path,
    ): array {
        $formats = [];
        $styles = [];
        $cellXfsDepth = null;

        foreach (self::elements($this->zip->contents($path)) as $element) {
            $name = $element->localName;

            if ($name === 'numFmt') {
                $formats[(int) $element->getAttribute('numFmtId')] = (string) $element->getAttribute('formatCode');

                continue;
            }

            if ($name === 'cellXfs') {
                $cellXfsDepth = $element->depth;

                continue;
            }

            if ($name === 'xf' && $cellXfsDepth !== null && $element->depth === $cellXfsDepth + 1) {
                $formatId = (int) $element->getAttribute('numFmtId');
                $styles[] = XlsxDates::kind(
                    formatId: $formatId,
                    formatCode: $formats[$formatId] ?? null,
                );
            }
        }

        return $styles;
    }

    /**
     * @return array{ids: array<string, string>, types: array<string, string>}
     *
     * @throws SerializerException
     * @throws SerializerInputException
     */
    private function relationships(
        string $source,
    ): array {
        $directory = \dirname($source);
        $path = ($directory === '.' || $directory === '' ? '' : $directory . '/') . '_rels/' . \basename($source) . '.rels';
        $relationships = [
            'ids' => [],
            'types' => [],
        ];

        if (!$this->zip->has($path)) {
            return $relationships;
        }

        foreach (self::elements($this->zip->contents($path)) as $element) {
            if ($element->localName !== 'Relationship' || $element->getAttribute('TargetMode') === 'External') {
                continue;
            }

            $target = self::resolve(
                source: $source,
                target: (string) $element->getAttribute('Target'),
            );

            $type = (string) $element->getAttribute('Type');
            $relationships['ids'][(string) $element->getAttribute('Id')] = $target;
            $relationships['types'][\substr($type, (int) \strrpos($type, '/') + 1)] ??= $target;
        }

        return $relationships;
    }

    /**
     * @throws SerializerException
     * @throws SerializerInputException
     */
    private function relationshipTarget(
        string $source,
        string $type,
    ): ?string {
        return $this->relationships($source)['types'][$type] ?? null;
    }

    private static function relationshipId(
        \XMLReader $element,
    ): string {
        foreach (self::RELATIONSHIP_NAMESPACES as $namespace) {
            $id = $element->getAttributeNs('id', $namespace);

            if ($id !== null) {
                return $id;
            }
        }

        return '';
    }

    private static function resolve(
        string $source,
        string $target,
    ): string {
        if (\str_starts_with($target, '/')) {
            return \ltrim($target, '/');
        }

        $directory = \dirname($source);
        $segments = $directory === '.' || $directory === ''
            ? []
            : \explode('/', $directory);

        foreach (\explode('/', $target) as $segment) {
            if ($segment === '..') {
                \array_pop($segments);

                continue;
            }

            if ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }

        return \implode('/', $segments);
    }

    public static function columnIndex(
        string $letters,
    ): int {
        $index = 0;

        foreach (\str_split($letters) as $letter) {
            $index = $index * 26 + \ord($letter) - 64;
        }

        return $index;
    }

    private static function unescape(
        string $value,
    ): string {
        return \preg_replace_callback(
            '/_x((?![dD][89a-fA-F])[0-9A-Fa-f]{4})_/',
            static fn (array $matches): string => \mb_chr((int) \hexdec($matches[1]), 'UTF-8'),
            $value,
        ) ?? $value;
    }

    /**
     * @return \Generator<int, \XMLReader>
     *
     * @throws SerializerInputException
     */
    private static function elements(
        string $xml,
    ): \Generator {
        yield from self::read(
            \XMLReader::fromString(
                source: $xml,
                flags: \LIBXML_NONET,
            ),
        );
    }

    /**
     * @return \Generator<int, \XMLReader>
     *
     * @throws SerializerInputException
     */
    private static function read(
        \XMLReader $reader,
    ): \Generator {
        $useInternalErrors = \libxml_use_internal_errors(true);

        \libxml_clear_errors();

        try {
            while (@$reader->read()) {
                if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                    throw SerializerInputException::fromXmlDoctype();
                }

                if ($reader->nodeType === \XMLReader::ELEMENT) {
                    yield $reader;
                }
            }

            foreach (\libxml_get_errors() as $error) {
                if ($error->level !== \LIBXML_ERR_WARNING) {
                    throw SerializerInputException::fromMalformedXml(\trim($error->message));
                }
            }
        } finally {
            \libxml_clear_errors();
            \libxml_use_internal_errors($useInternalErrors);
            $reader->close();
        }
    }
}
