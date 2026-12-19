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

use Fixture\Model\BinaryIdentifier\BinaryChild;
use Fixture\Model\BinaryIdentifier\BinaryOwner;
use Fixture\Model\BinaryIdentifier\BinaryTag;
use Tuxxedo\Model\Relation;
use Tuxxedo\Model\ValidationScope;
use Tuxxedo\Uuid\Ulid;
use Tuxxedo\Uuid\Uuid;
use Tuxxedo\Uuid\UuidV7;

abstract class AbstractBinaryIdentifierIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createBinaryIdentifierTables();
    }

    public function testBinaryUuidPrimaryKeyIsStoredAsSixteenBytes(): void
    {
        $owner = $this->saveOwner('first');

        $row = $this->connection->select(
            table: 'binary_owners',
        )
            ->select('id')
            ->execute()
            ->fetchAssoc();

        self::assertSame(
            Uuid::fromString($owner->id ?? '')->toBytes(),
            $row['id'],
        );
    }

    public function testBinaryUlidPrimaryKeyIsStoredAsSixteenBytes(): void
    {
        $tag = $this->saveTag('red');

        $row = $this->connection->select(
            table: 'binary_tags',
        )
            ->select('id')
            ->execute()
            ->fetchAssoc();

        self::assertSame(
            Ulid::fromString($tag->id ?? '')->toBytes(),
            $row['id'],
        );

        $refetched = $this->modelsManager->fetchById(
            class: BinaryTag::class,
            id: $tag->id ?? '',
        );

        self::assertSame($tag->id, $refetched->id);
        self::assertSame('red', $refetched->label);
    }

    public function testFetchByIdAcceptsTheCanonicalString(): void
    {
        $owner = $this->saveOwner('lookup');

        $refetched = $this->modelsManager->fetchById(
            class: BinaryOwner::class,
            id: $owner->id ?? '',
        );

        self::assertSame($owner->id, $refetched->id);
        self::assertSame('lookup', $refetched->label);
    }

    public function testExistsByIdAcceptsTheCanonicalString(): void
    {
        $owner = $this->saveOwner('exists');

        self::assertTrue(
            $this->modelsManager->existsById(
                class: BinaryOwner::class,
                id: $owner->id ?? '',
            ),
        );

        self::assertFalse(
            $this->modelsManager->existsById(
                class: BinaryOwner::class,
                id: UuidV7::generate()->value,
            ),
        );
    }

    public function testAggregateSaveWritesBinaryForeignKeysAndLoadsLazily(): void
    {
        $owner = $this->saveOwnerWithChildren(
            'aggregate',
            'first',
            'second',
        );

        $refetchedOwner = $this->modelsManager->fetchById(
            class: BinaryOwner::class,
            id: $owner->id ?? '',
        );

        self::assertInstanceOf(
            Relation::class,
            $refetchedOwner->children,
        );

        self::assertSame(
            2,
            $refetchedOwner->children->count(),
        );

        $childId = null;

        foreach ($refetchedOwner->children as $child) {
            self::assertSame($owner->id, $child->ownerId);

            $childId = $child->id;
        }

        $refetchedChild = $this->modelsManager->fetchById(
            class: BinaryChild::class,
            id: $childId ?? '',
        );

        self::assertInstanceOf(
            BinaryOwner::class,
            $refetchedChild->owner,
        );

        self::assertSame($owner->id, $refetchedChild->owner->id);
    }

    public function testEagerLoadedHasManyMatchesBinaryKeys(): void
    {
        $this->saveOwnerWithChildren(
            'alpha',
            'a1',
            'a2',
        );

        $this->saveOwnerWithChildren(
            'beta',
            'b1',
        );

        $owners = $this->modelsManager->query(BinaryOwner::class)
            ->with(
                with: [
                    'children' => static fn (Relation $relation): Relation => $relation,
                ],
            )
            ->fetchAll();

        $counts = [];

        foreach ($owners as $owner) {
            self::assertInstanceOf(
                Relation::class,
                $owner->children,
            );

            $counts[$owner->label] = $owner->children->count();
        }

        \ksort($counts);

        self::assertSame(
            [
                'alpha' => 2,
                'beta' => 1,
            ],
            $counts,
        );
    }

    public function testWhereHasMatchesBinaryKeys(): void
    {
        $this->saveOwnerWithChildren(
            'parent',
            'child',
        );

        $this->saveOwner('childless');

        self::assertSame(
            1,
            $this->modelsManager->query(BinaryOwner::class)
                ->whereHas(relationName: 'children')
                ->count(),
        );
    }

    public function testDeleteCascadesThroughBinaryForeignKeys(): void
    {
        $owner = $this->saveOwnerWithChildren(
            'doomed',
            'one',
            'two',
        );

        $refetched = $this->modelsManager->fetchById(
            class: BinaryOwner::class,
            id: $owner->id ?? '',
        );

        (void) $this->modelsManager->delete($refetched);

        self::assertSame(
            0,
            $this->connection->count(
                table: 'binary_children',
            )->count(),
        );
    }

    public function testBelongsToManyAddsAndLoadsThroughBinaryPivotKeys(): void
    {
        $this->saveOwner('tagged');

        $red = $this->saveTag('red');
        $blue = $this->saveTag('blue');
        $owner = $this->fetchOwnerByLabel('tagged');

        self::assertInstanceOf(
            Relation::class,
            $owner->tags,
        );

        $owner->tags->add($red);
        $owner->tags->add($blue);

        (void) $this->modelsManager->save($owner);

        self::assertSame(
            2,
            $this->connection->count(
                table: 'binary_owner_tag',
            )->count(),
        );

        self::assertSame(
            [
                'blue',
                'red',
            ],
            $this->tagLabels($this->fetchOwnerByLabel('tagged')),
        );

        $eager = $this->modelsManager->query(BinaryOwner::class)
            ->with(
                with: [
                    'tags' => static fn (Relation $relation): Relation => $relation,
                ],
            )
            ->fetchAll();

        foreach ($eager as $eagerOwner) {
            self::assertSame(
                [
                    'blue',
                    'red',
                ],
                $this->tagLabels($eagerOwner),
            );
        }
    }

    public function testBelongsToManyAcceptsCanonicalKeysAndSyncsAgainstStoredBytes(): void
    {
        $this->saveOwner('synced');

        $red = $this->saveTag('red');
        $blue = $this->saveTag('blue');
        $owner = $this->fetchOwnerByLabel('synced');

        self::assertInstanceOf(
            Relation::class,
            $owner->tags,
        );

        $owner->tags->add($red->id ?? '');
        $owner->tags->add($blue->id ?? '');

        (void) $this->modelsManager->save($owner);

        $owner = $this->fetchOwnerByLabel('synced');

        self::assertInstanceOf(
            Relation::class,
            $owner->tags,
        );

        $owner->tags->sync(
            [
                $red->id ?? '',
            ],
        );

        (void) $this->modelsManager->save($owner);

        self::assertSame(
            [
                'red',
            ],
            $this->tagLabels($this->fetchOwnerByLabel('synced')),
        );
    }

    private function saveOwner(
        string $label,
    ): BinaryOwner {
        $owner = new BinaryOwner();
        $owner->label = $label;

        return $this->modelsManager->save($owner);
    }

    private function saveOwnerWithChildren(
        string $label,
        string ...$childLabels,
    ): BinaryOwner {
        $owner = new BinaryOwner();
        $owner->label = $label;
        $owner->children = Relation::createFromBuilder(
            loaderBuilder: static fn (array $criteria, array $orderBy, ?int $limit, ?int $offset): iterable => [],
            countBuilder: static fn (array $criteria): int => 0,
            modelClass: BinaryChild::class,
        );

        foreach ($childLabels as $childLabel) {
            $child = new BinaryChild();
            $child->label = $childLabel;

            $owner->children->add($child);
        }

        (void) $this->modelsManager->save(
            model: $owner,
            scope: ValidationScope::AGGREGATE,
        );

        return $owner;
    }

    private function saveTag(
        string $label,
    ): BinaryTag {
        $tag = new BinaryTag();
        $tag->label = $label;

        return $this->modelsManager->save($tag);
    }

    private function fetchOwnerByLabel(
        string $label,
    ): BinaryOwner {
        $owner = $this->modelsManager->query(BinaryOwner::class)
            ->where('label', $label)
            ->first();

        self::assertInstanceOf(
            BinaryOwner::class,
            $owner,
        );

        return $owner;
    }

    /**
     * @return list<string>
     */
    private function tagLabels(
        BinaryOwner $owner,
    ): array {
        self::assertInstanceOf(
            Relation::class,
            $owner->tags,
        );

        $labels = [];

        foreach ($owner->tags as $tag) {
            $labels[] = $tag->label;
        }

        \sort($labels);

        return $labels;
    }
}
