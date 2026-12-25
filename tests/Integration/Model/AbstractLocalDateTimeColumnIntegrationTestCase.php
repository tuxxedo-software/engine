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

use Fixture\Model\LocalDateTimeRecord;
use Tuxxedo\Temporal\LocalDateTime;
use Tuxxedo\Temporal\LocalDateTimeInterface;

abstract class AbstractLocalDateTimeColumnIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->modelsManager->createTable(
            modelClass: LocalDateTimeRecord::class,
        )->execute();
    }

    public function testALocalDateTimeIsStoredAndReadBackAsItsWallClock(): void
    {
        $record = new LocalDateTimeRecord();
        $record->startsAt = LocalDateTime::of(
            year: 2026,
            month: 10,
            day: 25,
            hour: 2,
            minute: 30,
            second: 15,
        );

        $saved = $this->modelsManager->save($record);

        self::assertNotNull($saved->id);

        $reloaded = $this->modelsManager->fetchById(
            class: LocalDateTimeRecord::class,
            id: $saved->id,
        );

        self::assertInstanceOf(LocalDateTimeInterface::class, $reloaded->startsAt);
        self::assertSame('2026-10-25T02:30:15', $reloaded->startsAt->toIso8601());
    }

    public function testANullLocalDateTimeIsKept(): void
    {
        $saved = $this->modelsManager->save(new LocalDateTimeRecord());

        self::assertNotNull($saved->id);

        $reloaded = $this->modelsManager->fetchById(
            class: LocalDateTimeRecord::class,
            id: $saved->id,
        );

        self::assertNull($reloaded->startsAt);
    }
}
