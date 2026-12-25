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

namespace Unit\Serializer;

use Fixture\Serializer\Contact;
use Fixture\Serializer\Customer;
use Fixture\Serializer\Node;
use Fixture\Serializer\Schedule;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Serializer\MetaData\MetaDataReader;
use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Serializer\TabularColumn;
use Tuxxedo\Serializer\TabularMapper;

class TabularMapperTest extends TestCase
{
    private MetaDataReader $metaData;
    private TabularMapper $mapper;

    protected function setUp(): void
    {
        $this->metaData = new MetaDataReader();
        $this->mapper = new TabularMapper($this->metaData);
    }

    public function testColumnsWalkNestedObjectsFromMetadata(): void
    {
        self::assertSame(
            [
                'id',
                'full_name',
                'phone',
                'active',
                'balance',
                'status',
                'home_address.street',
                'home_address.city',
            ],
            \array_keys($this->mapper->columns($this->metaData->read(Contact::class))),
        );
    }

    public function testColumnsSkipIgnoredPropertiesAndKeepListsAsLeaves(): void
    {
        $columns = \array_keys($this->mapper->columns($this->metaData->read(Customer::class)));

        self::assertNotContains('secret', $columns);
        self::assertContains('addresses', $columns);
        self::assertContains('billing_address.city', $columns);
    }

    public function testColumnsKeepTemporalValuesAsLeaves(): void
    {
        self::assertSame(
            [
                'at',
                'day',
                'opensAt',
                'closesAt',
                'published',
                'createdAt',
            ],
            \array_keys($this->mapper->columns($this->metaData->read(Schedule::class))),
        );
    }

    public function testColumnsRejectSelfReferencingTypes(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Circular reference detected while encoding "Fixture\Serializer\Node"');

        $this->mapper->columns($this->metaData->read(Node::class));
    }

    public function testFlattenWritesNestedValuesAsDottedColumns(): void
    {
        self::assertSame(
            [
                'id' => 1,
                'home_address.street' => 'Main 1',
                'home_address.city' => 'Prague',
            ],
            $this->mapper->flatten(
                data: [
                    'id' => 1,
                    'home_address' => [
                        'street' => 'Main 1',
                        'city' => 'Prague',
                    ],
                ],
                metaData: $this->metaData->read(Contact::class),
            ),
        );
    }

    public function testFlattenRejectsLists(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Customer::$addresses" holds a list or map, which cannot be written to a cell');

        $this->mapper->flatten(
            data: [
                'addresses' => [
                    [
                        'street' => 'Main 1',
                    ],
                ],
            ],
            metaData: $this->metaData->read(Customer::class),
        );
    }

    public function testUnflattenRebuildsNestedValuesAndSkipsEmptyFields(): void
    {
        self::assertSame(
            [
                'id' => '1',
                'home_address' => [
                    'city' => 'Prague',
                ],
            ],
            $this->mapper->unflatten(
                header: [
                    'id',
                    'phone',
                    'home_address.street',
                    'home_address.city',
                ],
                fields: [
                    '1',
                    '',
                    null,
                    'Prague',
                ],
            ),
        );
    }

    public function testSelectKeepsTheOrderOfTheColumns(): void
    {
        self::assertSame(
            [
                'home_address.city',
                'id',
            ],
            \array_keys(
                $this->mapper->select(
                    available: $this->mapper->columns($this->metaData->read(Contact::class)),
                    columns: [
                        new TabularColumn(
                            key: 'home_address.city',
                            header: 'City',
                        ),
                        new TabularColumn(
                            key: 'id',
                            header: 'Number',
                        ),
                    ],
                ),
            ),
        );
    }

    public function testSelectRejectsDuplicateKeys(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Column "id" is listed more than once');

        $this->mapper->select(
            available: $this->mapper->columns($this->metaData->read(Contact::class)),
            columns: [
                new TabularColumn(
                    key: 'id',
                    header: 'Number',
                ),
                new TabularColumn(
                    key: 'id',
                    header: 'Id',
                ),
            ],
        );
    }

    public function testMapHeaderTurnsHeadersIntoKeysAndUnknownHeadersIntoNull(): void
    {
        self::assertSame(
            [
                'id',
                null,
                'home_address.city',
                null,
            ],
            $this->mapper->mapHeader(
                header: [
                    'Number',
                    'Notes',
                    'City',
                    null,
                ],
                columns: [
                    new TabularColumn(
                        key: 'home_address.city',
                        header: 'City',
                    ),
                    new TabularColumn(
                        key: 'id',
                        header: 'Number',
                    ),
                ],
            ),
        );
    }

    public function testUnflattenSkipsColumnsWithoutAKey(): void
    {
        self::assertSame(
            [
                'id' => '1',
            ],
            $this->mapper->unflatten(
                header: [
                    'id',
                    null,
                ],
                fields: [
                    '1',
                    'ignored',
                ],
            ),
        );
    }
}
