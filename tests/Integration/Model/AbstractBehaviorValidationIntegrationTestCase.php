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

namespace Integration\Model;

use Fixture\Model\BehaviorValidation\BehaviorValidatedItem;
use Fixture\Model\BehaviorValidation\BehaviorValidatedRecord;
use Fixture\Model\BehaviorValidation\BehaviorValidatedSubject;
use Tuxxedo\Model\Relation;
use Tuxxedo\Model\ValidationScope;
use Tuxxedo\Temporal\InstantInterface;
use Tuxxedo\Validator\Rule\Length\LengthViolationCode;
use Tuxxedo\Validator\ValidationException;

abstract class AbstractBehaviorValidationIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->modelsManager->createTable(
            modelClass: BehaviorValidatedSubject::class,
        )->execute();

        $this->modelsManager->createTable(
            modelClass: BehaviorValidatedRecord::class,
        )->execute();

        $this->modelsManager->createTable(
            modelClass: BehaviorValidatedItem::class,
        )->execute();
    }

    private function countRows(
        string $table,
    ): int {
        return $this->connection->count($table)->count();
    }

    private function newRecordWithItems(
        string $itemName,
    ): BehaviorValidatedRecord {
        $record = new BehaviorValidatedRecord();
        $record->name = 'record';
        $record->items = Relation::createFromBuilder(
            loaderBuilder: static fn (array $criteria, array $orderBy, ?int $limit, ?int $offset): iterable => [],
            countBuilder: static fn (array $criteria): int => 0,
            modelClass: BehaviorValidatedItem::class,
        );

        $item = new BehaviorValidatedItem();
        $item->name = $itemName;

        $record->items->add($item);

        return $record;
    }

    public function testInsertValidatesValuesSetByBehaviors(): void
    {
        $record = new BehaviorValidatedRecord();
        $record->name = 'record';

        $saved = $this->modelsManager->save($record);

        self::assertNotNull($saved->id);
        self::assertSame('inserted', $saved->state);
        self::assertInstanceOf(InstantInterface::class, $saved->createdAt);
    }

    public function testUpdateValidatesValuesSetByBehaviors(): void
    {
        $record = new BehaviorValidatedRecord();
        $record->name = 'record';

        $saved = $this->modelsManager->save($record);
        $saved->state = 'changed';

        (void) $this->modelsManager->save($saved);

        self::assertSame('updated', $saved->state);

        $reloaded = $this->modelsManager->fetchById(
            class: BehaviorValidatedRecord::class,
            id: (int) $saved->id,
        );

        self::assertSame('updated', $reloaded->state);
    }

    public function testFailingValidationWritesNothingIncludingTheMorphToParent(): void
    {
        $subject = new BehaviorValidatedSubject();
        $subject->name = 'subject';

        $record = new BehaviorValidatedRecord();
        $record->name = 'a-name-that-is-too-long';
        $record->subject = $subject;

        try {
            (void) $this->modelsManager->save($record);

            self::fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertCount(1, $exception->violations);
            self::assertSame('name', $exception->violations[0]->propertyPath);
            self::assertSame(
                LengthViolationCode::TOO_LONG,
                $exception->violations[0]->code,
            );
        }

        self::assertNull($subject->id);
        self::assertSame(0, $this->countRows('behavior_validated_subjects'));
        self::assertSame(0, $this->countRows('behavior_validated_records'));
    }

    public function testAggregateSaveValidatesValuesSetByBehaviors(): void
    {
        $record = $this->newRecordWithItems('item');

        $saved = $this->modelsManager->save(
            model: $record,
            scope: ValidationScope::AGGREGATE,
        );

        self::assertNotNull($saved->id);
        self::assertSame('inserted', $saved->state);
        self::assertSame(1, $this->countRows('behavior_validated_records'));
        self::assertSame(1, $this->countRows('behavior_validated_items'));
    }

    public function testAggregateSaveStillReportsAGenuineViolationAsOneException(): void
    {
        $record = $this->newRecordWithItems('an-item-name-that-is-too-long');

        try {
            (void) $this->modelsManager->save(
                model: $record,
                scope: ValidationScope::AGGREGATE,
            );

            self::fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertCount(1, $exception->violations);
            self::assertSame(
                LengthViolationCode::TOO_LONG,
                $exception->violations[0]->code,
            );
        }

        self::assertSame(0, $this->countRows('behavior_validated_records'));
        self::assertSame(0, $this->countRows('behavior_validated_items'));
    }
}
