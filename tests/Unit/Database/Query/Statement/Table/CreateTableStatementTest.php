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

namespace Unit\Database\Query\Statement\Table;

use PHPUnit\Framework\TestCase;
use Support\Database\StubConnection;
use Support\Database\StubDialect;
use Support\Database\StubResultSet;
use Tuxxedo\Database\DatabaseException;
use Tuxxedo\Database\Query\Parser\StatementParserResult;
use Tuxxedo\Database\Query\Statement\Table\CreateTableStatement;
use Tuxxedo\Database\Query\Statement\Table\TableIndexes;

class CreateTableStatementTest extends TestCase
{
    private static function dialectWithIndexes(): StubDialect
    {
        $dialect = new StubDialect();
        $dialect->createTableIndexesResult = new TableIndexes(
            definitions: [
                'INDEX "widgets_name_idx" ("name")',
            ],
            before: [
                new StatementParserResult(
                    sql: 'SET before',
                ),
            ],
            after: [
                new StatementParserResult(
                    sql: 'CREATE INDEX "widgets_label_idx" ON "widgets" ("label")',
                ),
            ],
        );

        return $dialect;
    }

    private function statement(
        StubConnection $connection,
        bool $ifNotExists = false,
    ): CreateTableStatement {
        $statement = new CreateTableStatement(
            table: 'widgets',
            connection: $connection,
        );

        if ($ifNotExists) {
            $statement->ifNotExists();
        }

        $statement->varchar(
            name: 'name',
            length: 50,
        );

        $statement->index('name');
        $statement->index('label');
        $statement->fullTextIndex('name');

        return $statement;
    }

    public function testCompilePlacesTheDialectIndexesAroundAndInsideTheCreateTable(): void
    {
        $connection = new StubConnection(
            dialectImpl: self::dialectWithIndexes(),
        );

        $statements = \explode(";\n", $this->statement($connection)->compile()->sql);

        self::assertCount(3, $statements);
        self::assertSame('SET before', $statements[0]);
        self::assertStringStartsWith('CREATE TABLE "widgets" (', $statements[1]);
        self::assertStringEndsWith(', INDEX "widgets_name_idx" ("name"))', $statements[1]);
        self::assertSame('CREATE INDEX "widgets_label_idx" ON "widgets" ("label")', $statements[2]);
    }

    public function testTheDialectGetsTheIndexesAndTheIfNotExistsFlag(): void
    {
        $dialect = new StubDialect();
        $connection = new StubConnection(
            dialectImpl: $dialect,
        );

        $this->statement($connection, ifNotExists: true)->compile();

        self::assertSame(
            [
                'table' => 'widgets',
                'indexes' => [
                    [
                        'name',
                    ],
                    [
                        'label',
                    ],
                ],
                'fullTextIndexes' => [
                    [
                        'name',
                    ],
                ],
                'ifNotExists' => true,
            ],
            $dialect->createTableIndexesArguments,
        );
    }

    public function testExecuteRunsExactlyTheCompiledStatements(): void
    {
        $connection = new StubConnection(
            dialectImpl: self::dialectWithIndexes(),
            queryHandler: static fn (string $sql): StubResultSet => new StubResultSet(),
        );

        $statement = $this->statement($connection);

        $statement->execute();

        self::assertSame(
            \explode(";\n", $statement->compile()->sql),
            $connection->recordedQueries,
        );
    }

    public function testCompileWithoutIndexesIsTheCreateTableAlone(): void
    {
        $connection = new StubConnection(
            dialectImpl: new StubDialect(),
        );

        $statement = new CreateTableStatement(
            table: 'widgets',
            connection: $connection,
        );

        $statement->integer(
            name: 'id',
        );

        self::assertStringNotContainsString(";\n", $statement->compile()->sql);
    }

    public function testCompileThrowsWithoutConnection(): void
    {
        $statement = new CreateTableStatement(
            table: 'widgets',
        );

        $statement->integer(
            name: 'id',
        );

        $this->expectException(DatabaseException::class);

        $statement->compile();
    }
}
