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

use Tuxxedo\Exception;

class SerializerException extends Exception
{
    /**
     * @param class-string $serializerClass
     */
    public static function fromValidatorRequired(
        string $serializerClass,
    ): self {
        return new self(
            message: \sprintf(
                'Serializer "%s" validates by default and needs a validator; pass one or set skipValidation to true',
                self::formatShortClass($serializerClass),
            ),
        );
    }

    public static function fromUnencodableValue(
        string $format,
        \Throwable $previous,
    ): self {
        return new self(
            message: \sprintf(
                'Value cannot be encoded as %s: %s',
                $format,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromUninstantiableClass(
        string $className,
    ): self {
        return new self(
            message: \sprintf(
                'Class "%s" cannot be instantiated by the serializer',
                $className,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromInstantiationFailure(
        string $className,
        \Throwable $previous,
    ): self {
        return new self(
            message: \sprintf(
                'Class "%s" could not be created: %s',
                $className,
                $previous->getMessage(),
            ),
            previous: $previous,
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromCircularReference(
        string $className,
    ): self {
        return new self(
            message: \sprintf(
                'Circular reference detected while encoding "%s"',
                $className,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromInvalidConverter(
        string $className,
        string $property,
        string $converter,
    ): self {
        return new self(
            message: \sprintf(
                'Converter "%s" on "%s::$%s" must implement ValueConverterInterface',
                $converter,
                $className,
                $property,
            ),
        );
    }

    public static function fromCsvCharacter(
        string $option,
        string $value,
    ): self {
        return new self(
            message: \sprintf(
                'CSV %s must be a single character, got "%s"',
                $option,
                $value,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromCsvBuffer(): self
    {
        return new self(
            message: 'Could not open a memory buffer for CSV',
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromTabularNestedValue(
        string $className,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Property "%s::$%s" holds a list or map, which cannot be written to a cell',
                $className,
                $property,
            ),
        );
    }

    public static function fromTabularUnknownColumn(
        string $key,
    ): self {
        return new self(
            message: \sprintf(
                'Column "%s" is not a column of the class',
                $key,
            ),
        );
    }

    public static function fromTabularDuplicateColumn(
        string $column,
    ): self {
        return new self(
            message: \sprintf(
                'Column "%s" is listed more than once',
                $column,
            ),
        );
    }

    public static function fromXmlCharacter(): self
    {
        return new self(
            message: 'Value contains a character that is not allowed in XML',
        );
    }

    public static function fromXmlName(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                '"%s" is not a valid XML element or attribute name',
                $name,
            ),
        );
    }

    /**
     * @param class-string $className
     */
    public static function fromXmlUnsupportedValue(
        string $className,
        string $property,
    ): self {
        return new self(
            message: \sprintf(
                'Property "%s::$%s" holds a value that cannot be written as XML',
                $className,
                $property,
            ),
        );
    }

    public static function fromInvalidValue(
        string $expected,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid value, expected %s',
                $expected,
            ),
        );
    }

    public static function fromUnformattableType(
        string $type,
    ): self {
        return new self(
            message: \sprintf(
                'Type "%s" cannot be used with a format',
                $type,
            ),
        );
    }

    public static function fromInvalidIdentifier(
        string $type,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid value, expected a valid "%s" identifier',
                $type,
            ),
        );
    }

    public static function fromInvalidPeriod(): self
    {
        return new self(
            message: 'Invalid value, expected a period in the format "start/end"',
        );
    }

    public static function fromXlsxSheetName(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid XLSX sheet name "%s": it must be 1 to 31 characters without []:*?/\\ and must not start or end with an apostrophe',
                $name,
            ),
        );
    }

    public static function fromXlsxSheetIndex(
        int $index,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid XLSX sheet index %d: it must not be negative',
                $index,
            ),
        );
    }

    public static function fromXlsxRange(
        string $range,
    ): self {
        return new self(
            message: \sprintf(
                'Invalid XLSX cell range "%s": expected a range such as "B2:F100" with the start before the end',
                $range,
            ),
        );
    }

    public static function fromXlsxNumber(
        string $value,
    ): self {
        return new self(
            message: \sprintf(
                'Unable to write "%s" as an XLSX number cell: expected a decimal number',
                $value,
            ),
        );
    }

    public static function fromXlsxMixedClasses(
        string $expected,
        string $actual,
    ): self {
        return new self(
            message: \sprintf(
                'Unable to write "%s" to an XLSX sheet of "%s": every value must be of the same class',
                $actual,
                $expected,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromXlsxTooLarge(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Unable to write "%s": XLSX parts and workbooks are limited to 4 GiB',
                $name,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromXlsxCompression(
        string $name,
    ): self {
        return new self(
            message: \sprintf(
                'Unable to compress or decompress "%s"',
                $name,
            ),
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public static function fromXlsxTemporaryFile(): self
    {
        return new self(
            message: 'Unable to create a temporary file for reading the XLSX sheet',
        );
    }
}
