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
use Tuxxedo\Serializer\MetaData\ClassMetaData;
use Tuxxedo\Serializer\MetaData\MetaDataReaderInterface;
use Tuxxedo\Serializer\MetaData\PropertyMetaData;
use Tuxxedo\Uuid\IdentifierInterface;

class TabularMapper
{
    public function __construct(
        private readonly MetaDataReaderInterface $metaData,
    ) {
    }

    /**
     * @param list<class-string> $parents
     * @return array<string, PropertyMetaData>
     *
     * @throws SerializerException
     */
    public function columns(
        ClassMetaData $metaData,
        string $prefix = '',
        array $parents = [],
    ): array {
        $className = $metaData->reflection->name;

        if (\in_array($className, $parents, true)) {
            throw SerializerException::fromCircularReference($className);
        }

        $columns = [];

        foreach ($metaData->properties as $property) {
            if (!$property->readable || $property->ignore) {
                continue;
            }

            $column = $prefix . $property->key;
            $typeName = $property->typeName;

            if ($typeName === null || !\class_exists($typeName) || !$this->isNested($property, $typeName)) {
                $columns[$column] = $property;

                continue;
            }

            $columns += $this->columns(
                metaData: $this->metaData->read($typeName),
                prefix: $column . '.',
                parents: [
                    ...$parents,
                    $className,
                ],
            );
        }

        return $columns;
    }

    /**
     * @param array<string, PropertyMetaData> $available
     * @param list<TabularColumnInterface> $columns
     * @return array<string, PropertyMetaData>
     *
     * @throws SerializerException
     */
    public function select(
        array $available,
        array $columns,
    ): array {
        $selected = [];
        $headers = [];

        foreach ($columns as $column) {
            if (isset($selected[$column->key])) {
                throw SerializerException::fromTabularDuplicateColumn($column->key);
            }

            if (isset($headers[$column->header])) {
                throw SerializerException::fromTabularDuplicateColumn($column->header);
            }

            $selected[$column->key] = $available[$column->key] ?? throw SerializerException::fromTabularUnknownColumn($column->key);
            $headers[$column->header] = true;
        }

        return $selected;
    }

    /**
     * @param list<string|null> $header
     * @param list<TabularColumnInterface> $columns
     * @return list<string|null>
     */
    public function mapHeader(
        array $header,
        array $columns,
    ): array {
        $keys = [];

        foreach ($columns as $column) {
            $keys[$column->header] = $column->key;
        }

        return \array_map(
            static fn (?string $cell): ?string => $cell !== null
                ? $keys[$cell] ?? null
                : null,
            $header,
        );
    }

    /**
     * @param array<mixed> $data
     * @return array<string, mixed>
     *
     * @throws SerializerException
     */
    public function flatten(
        array $data,
        ClassMetaData $metaData,
        string $prefix = '',
    ): array {
        $row = [];

        foreach ($metaData->properties as $property) {
            if (!\array_key_exists($property->key, $data)) {
                continue;
            }

            $value = $data[$property->key];
            $column = $prefix . $property->key;

            if (!\is_array($value)) {
                $row[$column] = $value;

                continue;
            }

            $typeName = $property->typeName;

            if ($typeName === null || !\class_exists($typeName) || !$this->isNested($property, $typeName)) {
                throw SerializerException::fromTabularNestedValue(
                    className: $metaData->reflection->name,
                    property: $property->name,
                );
            }

            $row += $this->flatten(
                data: $value,
                metaData: $this->metaData->read($typeName),
                prefix: $column . '.',
            );
        }

        return $row;
    }

    /**
     * @param list<string|null> $header
     * @param list<string|null> $fields
     * @return array<mixed>
     */
    public function unflatten(
        array $header,
        array $fields,
    ): array {
        $row = [];

        foreach ($header as $index => $column) {
            $value = $fields[$index] ?? null;

            if ($column === null || $value === null || $value === '') {
                continue;
            }

            $row = $this->assign(
                target: $row,
                segments: \explode('.', $column),
                value: $value,
            );
        }

        return $row;
    }

    /**
     * @param array<mixed> $target
     * @param non-empty-list<string> $segments
     * @return array<mixed>
     */
    private function assign(
        array $target,
        array $segments,
        string $value,
    ): array {
        $segment = \array_shift($segments);

        if (\sizeof($segments) === 0) {
            $target[$segment] = $value;

            return $target;
        }

        $child = $target[$segment] ?? [];
        $target[$segment] = $this->assign(
            target: \is_array($child)
                ? $child
                : [],
            segments: $segments,
            value: $value,
        );

        return $target;
    }

    private function isNested(
        PropertyMetaData $property,
        string $typeName,
    ): bool {
        return !$property->builtin &&
            $property->converter === null &&
            $property->listOf === null &&
            $property->mapOf === null &&
            !\enum_exists($typeName) &&
            !TemporalConverter::supports($typeName) &&
            !\is_a($typeName, IdentifierInterface::class, true);
    }
}
