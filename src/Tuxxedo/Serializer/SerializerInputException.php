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

class SerializerInputException extends SerializerException
{
    public static function fromMalformedInput(
        string $format,
        \Throwable $previous,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed %s input: %s',
                $format,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    public static function fromExpectedObject(
        string $format,
    ): self {
        return new self(
            message: \sprintf(
                'The %s root must be an object',
                $format,
            ),
        );
    }

    public static function fromExpectedList(
        string $format,
    ): self {
        return new self(
            message: \sprintf(
                'The %s root must be a list',
                $format,
            ),
        );
    }

    public static function fromCsvColumnCount(
        int $row,
        int $expected,
        int $actual,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed CSV input: row %d has %d fields, the header has %d',
                $row,
                $actual,
                $expected,
            ),
        );
    }

    public static function fromMalformedXml(
        string $reason,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XML input: %s',
                $reason,
            ),
        );
    }

    public static function fromEmptyXml(): self
    {
        return new self(
            message: 'XML input is empty',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromXmlWithoutRoot(): self
    {
        return new self(
            message: 'XML input has no root element',
        );
    }

    public static function fromXmlDoctype(): self
    {
        return new self(
            message: 'XML input must not contain a DOCTYPE',
        );
    }

    public static function fromNonArrayKey(
        string $format,
        string $key,
    ): self {
        return new self(
            message: \sprintf(
                'The %s value at key "%s" must be an object or list',
                $format,
                $key,
            ),
        );
    }

    public static function fromXlsxNotZip(): self
    {
        return new self(
            message: 'Malformed XLSX input: the input is not a ZIP archive',
        );
    }

    public static function fromXlsxSplitZip(): self
    {
        return new self(
            message: 'Malformed XLSX input: split ZIP archives are not supported',
        );
    }

    public static function fromXlsxCorruptDirectory(): self
    {
        return new self(
            message: 'Malformed XLSX input: the ZIP central directory is corrupt',
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromXlsxTruncatedHeader(): self
    {
        return new self(
            message: 'Malformed XLSX input: a ZIP header is truncated',
        );
    }

    public static function fromXlsxCorruptLocalHeader(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: the ZIP header of "%s" is corrupt',
                $name,
            ),
        );
    }

    public static function fromXlsxTruncatedPart(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: "%s" is truncated',
                $name,
            ),
        );
    }

    public static function fromXlsxInvalidDeflate(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: "%s" is not valid DEFLATE data',
                $name,
            ),
        );
    }

    public static function fromXlsxEncryptedZip(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: "%s" is encrypted',
                $name,
            ),
        );
    }

    public static function fromXlsxZip64(): self
    {
        return new self(
            message: 'Malformed XLSX input: ZIP64 archives are not supported',
        );
    }

    public static function fromXlsxUnsupportedCompression(
        string $name,
        int $method,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: "%s" uses unsupported compression method %d',
                $name,
                $method,
            ),
        );
    }

    public static function fromXlsxMissingPart(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: the part "%s" is missing',
                $name,
            ),
        );
    }

    public static function fromXlsxChecksum(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: the checksum of "%s" does not match',
                $name,
            ),
        );
    }

    public static function fromXlsxUnknownSheet(
        string|int $sheet,
    ): self {
        return new self(
            message: \is_int($sheet)
                ? \sprintf(
                    'The XLSX workbook has no sheet at index %d',
                    $sheet,
                )
                : \sprintf(
                    'The XLSX workbook has no sheet named "%s"',
                    $sheet,
                ),
        );
    }

    public static function fromXlsxSharedString(
        string $cell,
    ): self {
        return new self(
            message: \sprintf(
                'Malformed XLSX input: cell %s refers to a shared string that does not exist',
                $cell,
            ),
        );
    }

    public static function fromXlsxErrorCell(
        string $cell,
        string $error,
    ): self {
        return new self(
            message: \sprintf(
                'The XLSX cell %s holds the error %s',
                $cell,
                $error,
            ),
        );
    }
}
