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

namespace Integration\Database\Query\Statement\Driver\Pdo\Pgsql;

use Integration\Database\Query\Statement\AbstractAlterTableBuilderIntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Support\Database\DatabaseServerProbe;
use Support\Database\PdoPgsqlConnectionFactory;
use Support\Database\PgsqlSchemaProvider;
use Support\Database\RealDatabaseIntegrationSetup;
use Support\Database\SchemaProvider;
use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Driver\ConnectionInterface;
use Tuxxedo\Database\Query\Statement\Table\Column\EnumerationColumn;

#[RequiresPhpExtension('pdo_pgsql')]
class PdoPgsqlAlterTableBuilderIntegrationTest extends AbstractAlterTableBuilderIntegrationTestCase
{
    use RealDatabaseIntegrationSetup;

    protected function realDatabaseSkipReason(): ?string
    {
        return DatabaseServerProbe::pgsqlUnavailableReason();
    }

    protected function createConnection(): ConnectionInterface
    {
        return PdoPgsqlConnectionFactory::create();
    }

    protected function schemaProvider(): SchemaProvider
    {
        return new PgsqlSchemaProvider();
    }

    public function testChangeColumnReplacesEnumerationCheck(): void
    {
        $table = $this->connection->createTable(
            table: 'widgets',
        );

        $table->enumeration(
            name: 'status',
            values: [
                'draft',
                'published',
            ],
        );

        $table->execute();

        $this->connection->alterTable(
            table: 'widgets',
        )
            ->changeColumn(
                column: new EnumerationColumn(
                    name: 'status',
                    values: [
                        'draft',
                        'published',
                        'archived',
                    ],
                ),
            )
            ->execute();

        $this->connection->insert(
            table: 'widgets',
        )
            ->set(
                column: 'status',
                value: 'archived',
            )
            ->execute();

        $this->expectException(DatabaseException::class);

        $this->connection->insert(
            table: 'widgets',
        )
            ->set(
                column: 'status',
                value: 'bogus',
            )
            ->execute();
    }
}
