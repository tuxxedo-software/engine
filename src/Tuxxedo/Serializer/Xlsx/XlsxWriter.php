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

use Tuxxedo\Serializer\MetaData\PropertyMetaData;
use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Temporal\TimeZoneInterface;

class XlsxWriter
{
    private const string XML_DECLARATION = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    private const string MAIN_NAMESPACE = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const string RELATIONSHIPS_NAMESPACE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const string CONTENT_TYPES = self::XML_DECLARATION
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    private const string ROOT_RELATIONSHIPS = self::XML_DECLARATION
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . self::RELATIONSHIPS_NAMESPACE . '/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    private const string WORKBOOK_RELATIONSHIPS = self::XML_DECLARATION
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . self::RELATIONSHIPS_NAMESPACE . '/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="' . self::RELATIONSHIPS_NAMESPACE . '/styles" Target="styles.xml"/>'
        . '</Relationships>';

    private const string STYLES = self::XML_DECLARATION
        . '<styleSheet xmlns="' . self::MAIN_NAMESPACE . '">'
        . '<numFmts count="3">'
        . '<numFmt numFmtId="164" formatCode="yyyy-mm-dd"/>'
        . '<numFmt numFmtId="165" formatCode="hh:mm:ss"/>'
        . '<numFmt numFmtId="166" formatCode="yyyy-mm-dd hh:mm:ss"/>'
        . '</numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="5">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    private const int BOLD_STYLE = 4;

    private const string FROZEN_HEADER = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';

    public function __construct(
        private readonly string $sheetName,
        private readonly TimeZoneInterface $timeZone,
        private readonly bool $boldHeader,
        private readonly bool $freezeHeader,
    ) {
    }

    /**
     * @param iterable<string> $rows
     * @return \Generator<int, string>
     *
     * @throws SerializerException
     */
    public function write(
        iterable $rows,
    ): \Generator {
        $zip = new ZipWriter();

        yield from $zip->entry(
            name: '[Content_Types].xml',
            chunks: [
                self::CONTENT_TYPES,
            ],
        );

        yield from $zip->entry(
            name: '_rels/.rels',
            chunks: [
                self::ROOT_RELATIONSHIPS,
            ],
        );

        yield from $zip->entry(
            name: 'xl/workbook.xml',
            chunks: [
                self::XML_DECLARATION
                . '<workbook xmlns="' . self::MAIN_NAMESPACE . '" xmlns:r="' . self::RELATIONSHIPS_NAMESPACE . '">'
                . '<sheets><sheet name="' . self::escape($this->sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',
            ],
        );

        yield from $zip->entry(
            name: 'xl/_rels/workbook.xml.rels',
            chunks: [
                self::WORKBOOK_RELATIONSHIPS,
            ],
        );

        yield from $zip->entry(
            name: 'xl/styles.xml',
            chunks: [
                self::STYLES,
            ],
        );

        yield from $zip->entry(
            name: 'xl/worksheets/sheet1.xml',
            chunks: $this->sheet($rows),
        );

        yield from $zip->finish();
    }

    /**
     * @param iterable<string> $rows
     * @return \Generator<int, string>
     */
    private function sheet(
        iterable $rows,
    ): \Generator {
        yield self::XML_DECLARATION . '<worksheet xmlns="' . self::MAIN_NAMESPACE . '">' . ($this->freezeHeader ? self::FROZEN_HEADER : '') . '<sheetData>';

        foreach ($rows as $row) {
            yield $row;
        }

        yield '</sheetData></worksheet>';
    }

    /**
     * @param list<string> $columns
     */
    public function header(
        array $columns,
    ): string {
        $xml = '<row r="1">';

        foreach ($columns as $index => $column) {
            $xml .= self::text(
                reference: self::column($index + 1) . '1',
                value: $column,
                style: $this->boldHeader
                    ? self::BOLD_STYLE
                    : null,
            );
        }

        return $xml . '</row>';
    }

    /**
     * @param array<string, PropertyMetaData> $columns
     * @param array<string, mixed> $values
     *
     * @throws SerializerException
     */
    public function row(
        int $number,
        array $columns,
        array $values,
    ): string {
        $xml = '<row r="' . $number . '">';
        $index = 0;

        foreach ($columns as $column => $property) {
            $index++;

            $value = $values[$column] ?? null;

            if ($value === null) {
                continue;
            }

            $xml .= $this->cell(
                reference: self::column($index) . $number,
                property: $property,
                value: $value,
            );
        }

        return $xml . '</row>';
    }

    /**
     * @throws SerializerException
     */
    private function cell(
        string $reference,
        PropertyMetaData $property,
        mixed $value,
    ): string {
        if (\is_bool($value)) {
            return '<c r="' . $reference . '" t="b"><v>' . ($value ? '1' : '0') . '</v></c>';
        }

        if (\is_float($value) && !\is_finite($value)) {
            throw SerializerException::fromInvalidValue('a finite number');
        }

        if (\is_int($value) || \is_float($value)) {
            return '<c r="' . $reference . '"><v>' . $value . '</v></c>';
        }

        if (!\is_string($value)) {
            throw SerializerException::fromInvalidValue('a scalar XLSX cell'); // @codeCoverageIgnore
        }

        if ($property->xlsxNumber) {
            if (\preg_match('/\A-?[0-9]+(?:\.[0-9]+)?\z/', $value) !== 1) {
                throw SerializerException::fromXlsxNumber($value);
            }

            return '<c r="' . $reference . '"><v>' . $value . '</v></c>';
        }

        $date = $property->converter === null && $property->typeName !== null ? XlsxDates::toSerial($value, $property->typeName, $this->timeZone) : null;

        if ($date !== null) {
            return '<c r="' . $reference . '" s="' . $date[1] . '"><v>' . $date[0] . '</v></c>';
        }

        return self::text(
            reference: $reference,
            value: $value,
        );
    }

    private static function text(
        string $reference,
        string $value,
        ?int $style = null,
    ): string {
        return '<c r="' . $reference . '"' . ($style !== null ? ' s="' . $style . '"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' . self::escape($value) . '</t></is></c>';
    }

    private static function escape(
        string $value,
    ): string {
        $value = \preg_replace('/_(x[0-9A-Fa-f]{4}_)/', '_x005F_$1', $value) ?? $value;
        $value = \preg_replace_callback(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F]/',
            static fn (array $matches): string => \sprintf('_x%04X_', \ord($matches[0])),
            $value,
        ) ?? $value;

        return \htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function column(
        int $index,
    ): string {
        $letters = '';

        while ($index > 0) {
            $index--;

            $letters = \chr(65 + $index % 26) . $letters;
            $index = \intdiv($index, 26);
        }

        return $letters;
    }
}
