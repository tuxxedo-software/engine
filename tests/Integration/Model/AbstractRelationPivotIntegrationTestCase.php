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

use Fixture\Model\Pivot\PivotCategory;
use Fixture\Model\Pivot\PivotCategoryProduct;
use Fixture\Model\Pivot\PivotLabelable;
use Fixture\Model\Pivot\PivotProduct;
use Fixture\Model\Priority;
use Tuxxedo\Database\Query\Statement\SelectStatementInterface;
use Tuxxedo\Model\ModelException;
use Tuxxedo\Model\Relation;
use Tuxxedo\Model\RelationSubqueryInterface;

abstract class AbstractRelationPivotIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createPivotProductsTable();
        $this->createPivotCategoriesTable();
        $this->createPivotCategoryProductTable();
        $this->createPivotLabelablesTable();

        foreach (
            [
                1 => 'Shirt',
                2 => 'Hat',
            ] as $id => $name
        ) {
            $this->connection->insert(
                table: 'pivot_products',
            )
                ->set(column: 'id', value: $id)
                ->set(column: 'name', value: $name)
                ->execute();
        }

        foreach (
            [
                10 => 'Men',
                11 => 'Sale',
                12 => 'New',
            ] as $id => $name
        ) {
            $this->connection->insert(
                table: 'pivot_categories',
            )
                ->set(column: 'id', value: $id)
                ->set(column: 'name', value: $name)
                ->execute();
        }

        $this->seedCategoryProduct(
            productId: 1,
            categoryId: 10,
            sort: 1,
            priority: 2,
            note: 'main',
        );

        $this->seedCategoryProduct(
            productId: 1,
            categoryId: 11,
            sort: 2,
            priority: 1,
            note: null,
        );

        $this->seedCategoryProduct(
            productId: 2,
            categoryId: 12,
            sort: 5,
            priority: 3,
            note: null,
        );

        $this->connection->insert(
            table: 'pivot_labelables',
        )
            ->set(column: 'labelable_type', value: PivotProduct::class)
            ->set(column: 'labelable_id', value: 1)
            ->set(column: 'category_id', value: 12)
            ->set(column: 'weight', value: 5)
            ->execute();
    }

    private function seedCategoryProduct(
        int $productId,
        int $categoryId,
        int $sort,
        int $priority,
        ?string $note,
    ): void {
        $this->connection->insert(
            table: 'pivot_category_product',
        )
            ->set(column: 'product_id', value: $productId)
            ->set(column: 'category_id', value: $categoryId)
            ->set(column: 'sort', value: $sort)
            ->set(column: 'priority', value: $priority)
            ->set(column: 'note', value: $note)
            ->execute();
    }

    /**
     * @return Relation<PivotCategory>
     */
    private function categoriesOf(
        int $productId,
    ): Relation {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: $productId,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        return $product->categories;
    }

    /**
     * @return Relation<PivotCategory>
     */
    private function labelsOf(
        int $productId,
    ): Relation {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: $productId,
        );

        self::assertInstanceOf(Relation::class, $product->labels);

        return $product->labels;
    }

    /**
     * @param iterable<PivotCategory> $categories
     * @return list<string>
     */
    private function names(
        iterable $categories,
    ): array {
        $names = [];

        foreach ($categories as $category) {
            $names[] = $category->name;
        }

        \sort($names);

        return $names;
    }

    private function categoryPivot(
        int $productId,
        int $categoryId,
    ): PivotCategoryProduct {
        $pivot = $this->categoriesOf($productId)->pivotFor($categoryId);

        self::assertInstanceOf(PivotCategoryProduct::class, $pivot);

        return $pivot;
    }

    private function countLinks(
        int $productId,
    ): int {
        return $this->connection->count(
            table: 'pivot_category_product',
        )
            ->where(column: 'product_id', value: $productId)
            ->count();
    }

    public function testPivotForReadsPivotModelLazily(): void
    {
        $categories = $this->categoriesOf(1);
        $men = $categories->pivotFor(10);

        self::assertInstanceOf(PivotCategoryProduct::class, $men);
        self::assertSame(1, $men->sort);
        self::assertSame(Priority::MEDIUM, $men->priority);
        self::assertSame('main', $men->note);

        $sale = $this->modelsManager->fetchById(
            class: PivotCategory::class,
            id: 11,
        );

        $salePivot = $categories->pivotFor($sale);

        self::assertInstanceOf(PivotCategoryProduct::class, $salePivot);
        self::assertSame(2, $salePivot->sort);
        self::assertNull($salePivot->note);
        self::assertNull($categories->pivotFor(12));
    }

    public function testPivotForUsesEagerLoadedPivots(): void
    {
        /** @var list<PivotProduct> $products */
        $products = \iterator_to_array($this->modelsManager->findAll(
            class: PivotProduct::class,
            with: [
                'categories' => null,
            ],
        ), preserve_keys: false);

        $sorts = [];

        foreach ($products as $product) {
            self::assertInstanceOf(Relation::class, $product->categories);
            self::assertNotNull($product->categories->pivot);
            self::assertTrue($product->categories->pivot->isLoaded());

            foreach ($product->categories as $category) {
                $pivot = $product->categories->pivotFor($category);

                self::assertInstanceOf(PivotCategoryProduct::class, $pivot);

                $sorts[$product->name . '/' . $category->name] = $pivot->sort;
            }
        }

        \ksort($sorts);

        self::assertSame(
            [
                'Hat/New' => 5,
                'Shirt/Men' => 1,
                'Shirt/Sale' => 2,
            ],
            $sorts,
        );
    }

    public function testAddByKeyShowsTargetBeforeSaveAndInsertsPivotValues(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->add(
            item: 12,
            pivot: [
                'sort' => 3,
                'priority' => Priority::HIGH,
                'note' => 'fresh',
            ],
        );

        self::assertSame(
            [
                'Men',
                'New',
                'Sale',
            ],
            $this->names($product->categories),
        );

        (void) $this->modelsManager->save($product);

        $pivot = $this->categoryPivot(1, 12);

        self::assertSame(3, $pivot->sort);
        self::assertSame(Priority::HIGH, $pivot->priority);
        self::assertSame('fresh', $pivot->note);
        self::assertSame(3, $this->countLinks(1));
    }

    public function testAddOfLinkedTargetUpdatesOnlyGivenPivotValues(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->add(
            item: 10,
            pivot: [
                'sort' => 9,
            ],
        );

        $product->categories->add(11);

        (void) $this->modelsManager->save($product);

        $pivot = $this->categoryPivot(1, 10);

        self::assertSame(9, $pivot->sort);
        self::assertSame('main', $pivot->note);
        self::assertSame(2, $this->countLinks(1));
    }

    public function testRemoveByKeyDeletesPivotRow(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->remove(11);

        self::assertSame(
            [
                'Men',
            ],
            $this->names($product->categories),
        );

        (void) $this->modelsManager->save($product);

        self::assertSame(
            [
                'Men',
            ],
            $this->names($this->categoriesOf(1)),
        );

        self::assertSame(1, $this->countLinks(2));
    }

    public function testSyncReplacesSetAndKeepsPivotValuesOfKeptRows(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->sync(
            [
                11,
                12,
            ],
        );

        self::assertSame(
            [
                'New',
                'Sale',
            ],
            $this->names($product->categories),
        );

        (void) $this->modelsManager->save($product);

        self::assertSame(
            [
                'New',
                'Sale',
            ],
            $this->names($this->categoriesOf(1)),
        );

        self::assertSame(2, $this->categoryPivot(1, 11)->sort);
        self::assertSame(0, $this->categoryPivot(1, 12)->sort);
        self::assertSame(1, $this->countLinks(2));
    }

    public function testSyncCombinesWithLaterAddAndRemove(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->sync(
            [
                10,
                11,
            ],
        );

        $product->categories->add(
            item: 12,
            pivot: [
                'sort' => 4,
            ],
        );

        $product->categories->remove(11);

        (void) $this->modelsManager->save($product);

        self::assertSame(
            [
                'Men',
                'New',
            ],
            $this->names($this->categoriesOf(1)),
        );

        self::assertSame(4, $this->categoryPivot(1, 12)->sort);
        self::assertFalse($product->categories->hasPendingChanges());
    }

    public function testSyncToEmptyDeletesAllRows(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->sync([]);

        self::assertSame(0, $product->categories->count());

        (void) $this->modelsManager->save($product);

        self::assertSame(0, $this->countLinks(1));
    }

    public function testLastOperationWinsOnTheSameTarget(): void
    {
        $categories = $this->categoriesOf(1);

        $categories->add(12);
        $categories->remove(12);

        self::assertSame([], $categories->pendingAdds);
        self::assertSame(1, \sizeof($categories->pendingRemoves));

        $categories->remove(10);
        $categories->add(10);

        self::assertSame(1, \sizeof($categories->pendingAdds));
        self::assertSame(1, \sizeof($categories->pendingRemoves));
    }

    public function testModelAndKeyOfTheSameTargetShareIdentity(): void
    {
        $categories = $this->categoriesOf(1);
        $men = $this->modelsManager->fetchById(
            class: PivotCategory::class,
            id: 10,
        );

        $categories->remove($men);
        $categories->add(10);

        self::assertSame([], $categories->pendingRemoves);
        self::assertSame(1, \sizeof($categories->pendingAdds));
    }

    public function testChangedPivotModelIsSavedWithParent(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $pivot = $product->categories->pivotFor(10);

        self::assertInstanceOf(PivotCategoryProduct::class, $pivot);

        $pivot->sort = 7;
        $pivot->priority = Priority::LOW;

        (void) $this->modelsManager->save($product);

        $reloaded = $this->categoryPivot(1, 10);

        self::assertSame(7, $reloaded->sort);
        self::assertSame(Priority::LOW, $reloaded->priority);
    }

    public function testPivotForShowsPendingValuesOfALinkedTarget(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->add(
            item: 10,
            pivot: [
                'sort' => 9,
            ],
        );

        $pivot = $product->categories->pivotFor(10);

        self::assertInstanceOf(PivotCategoryProduct::class, $pivot);
        self::assertSame(9, $pivot->sort);
        self::assertSame('main', $pivot->note);
        self::assertSame($pivot, $product->categories->pivotFor(10));

        (void) $this->modelsManager->save($product);

        self::assertSame(9, $this->categoryPivot(1, 10)->sort);
    }

    public function testPivotForGivesAPivotForAPendingNewLinkAndSavesItsEdits(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->add(
            item: 12,
            pivot: [
                'sort' => 3,
            ],
        );

        $pivot = $product->categories->pivotFor(12);

        self::assertInstanceOf(PivotCategoryProduct::class, $pivot);
        self::assertSame(1, $pivot->productId);
        self::assertSame(12, $pivot->categoryId);
        self::assertSame(3, $pivot->sort);
        self::assertNull($pivot->note);
        self::assertSame($pivot, $product->categories->pivotFor(12));

        $pivot->note = 'edited';

        (void) $this->modelsManager->save($product);

        $reloaded = $this->categoryPivot(1, 12);

        self::assertSame(3, $reloaded->sort);
        self::assertSame('edited', $reloaded->note);
        self::assertSame(3, $this->countLinks(1));
    }

    public function testEditsAndLaterAddsOnAPresentedPivotApplyInOrder(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->add(
            item: 10,
            pivot: [
                'sort' => 9,
            ],
        );

        $product->categories->add(
            item: 12,
            pivot: [
                'sort' => 3,
            ],
        );

        $men = $product->categories->pivotFor(10);
        $new = $product->categories->pivotFor(12);

        self::assertInstanceOf(PivotCategoryProduct::class, $men);
        self::assertInstanceOf(PivotCategoryProduct::class, $new);

        $men->sort = 6;
        $new->sort = 4;

        $product->categories->add(
            item: 10,
            pivot: [
                'note' => 'late',
            ],
        );

        $product->categories->add(
            item: 12,
            pivot: [
                'priority' => Priority::HIGH,
            ],
        );

        self::assertSame('late', $men->note);
        self::assertSame(Priority::HIGH, $new->priority);

        (void) $this->modelsManager->save($product);

        $reloadedMen = $this->categoryPivot(1, 10);
        $reloadedNew = $this->categoryPivot(1, 12);

        self::assertSame(6, $reloadedMen->sort);
        self::assertSame('late', $reloadedMen->note);
        self::assertSame(4, $reloadedNew->sort);
        self::assertSame(Priority::HIGH, $reloadedNew->priority);
    }

    public function testPivotForFollowsAPendingRemoveAndSync(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->remove(10);

        self::assertNull($product->categories->pivotFor(10));

        $product->categories->sync(
            [
                11,
                12,
            ],
        );

        self::assertNull($product->categories->pivotFor(10));

        $sale = $product->categories->pivotFor(11);
        $new = $product->categories->pivotFor(12);

        self::assertInstanceOf(PivotCategoryProduct::class, $sale);
        self::assertInstanceOf(PivotCategoryProduct::class, $new);
        self::assertSame(2, $sale->sort);
        self::assertSame(12, $new->categoryId);
        self::assertSame(0, $new->sort);

        $new->note = 'synced';

        (void) $this->modelsManager->save($product);

        self::assertSame(
            [
                'New',
                'Sale',
            ],
            $this->names($this->categoriesOf(1)),
        );

        self::assertSame('synced', $this->categoryPivot(1, 12)->note);
    }

    public function testRemoveSyncAndClearPendingDropAPresentedNewPivot(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->categories);

        $product->categories->add(
            item: 12,
            pivot: [
                'sort' => 3,
            ],
        );

        $removed = $product->categories->pivotFor(12);

        self::assertInstanceOf(PivotCategoryProduct::class, $removed);

        $product->categories->remove(12);
        $product->categories->add(12);

        $readded = $product->categories->pivotFor(12);

        self::assertInstanceOf(PivotCategoryProduct::class, $readded);
        self::assertNotSame($removed, $readded);
        self::assertSame(0, $readded->sort);

        $product->categories->sync(
            [
                10,
                11,
                12,
            ],
        );

        $synced = $product->categories->pivotFor(12);

        self::assertInstanceOf(PivotCategoryProduct::class, $synced);
        self::assertNotSame($readded, $synced);

        $synced->note = 'dropped';

        $product->categories->clearPending();

        self::assertNull($product->categories->pivotFor(12));

        (void) $this->modelsManager->save($product);

        self::assertSame(2, $this->countLinks(1));
    }

    public function testMorphToManyPivotForGivesAPivotForAPendingNewLink(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->labels);

        $product->labels->add(
            item: 10,
            pivot: [
                'weight' => 4,
            ],
        );

        $pivot = $product->labels->pivotFor(10);

        self::assertInstanceOf(PivotLabelable::class, $pivot);
        self::assertSame(PivotProduct::class, $pivot->labelableType);
        self::assertSame(1, $pivot->labelableId);
        self::assertSame(4, $pivot->weight);

        $pivot->weight = 8;

        (void) $this->modelsManager->save($product);

        $reloaded = $this->labelsOf(1)->pivotFor(10);

        self::assertInstanceOf(PivotLabelable::class, $reloaded);
        self::assertNotNull($reloaded->id);
        self::assertSame(8, $reloaded->weight);
    }

    public function testUnknownPivotPropertyIsRejected(): void
    {
        $categories = $this->categoriesOf(1);

        $properties = [
            'missing',
            'productId',
            'categoryId',
        ];

        foreach ($properties as $property) {
            try {
                $categories->add(
                    item: 12,
                    pivot: [
                        $property => 1,
                    ],
                );

                self::fail('Expected ModelException for pivot value ' . $property);
            } catch (ModelException $exception) {
                self::assertStringContainsString(
                    'Pivot value "' . $property . '"',
                    $exception->getMessage(),
                );
            }
        }

        self::assertSame([], $categories->pendingAdds);
    }

    public function testInvalidKeysAreRejected(): void
    {
        $categories = $this->categoriesOf(1);

        try {
            $categories->add(
                [
                    'id' => 12,
                ],
            );

            self::fail('Expected ModelException was not thrown');
        } catch (ModelException $exception) {
            self::assertStringContainsString(
                'expected a model or a single key value',
                $exception->getMessage(),
            );
        }

        self::assertNotNull($categories->pivot);

        try {
            $categories->pivot->keyOf(new PivotProduct());

            self::fail('Expected ModelException was not thrown');
        } catch (ModelException $exception) {
            self::assertStringContainsString(
                'expected an instance of "' . PivotCategory::class . '"',
                $exception->getMessage(),
            );
        }
    }

    public function testUnsavedTargetHasNoPivotAndNothingToRemove(): void
    {
        $categories = $this->categoriesOf(1);
        $unsaved = new PivotCategory();

        self::assertNull($categories->pivotFor($unsaved));

        $categories->remove($unsaved);

        self::assertSame([], $categories->pendingRemoves);
        self::assertFalse($categories->hasPendingChanges());
    }

    public function testMissingTargetKeyIsDroppedFromIteration(): void
    {
        $categories = $this->categoriesOf(1);

        $categories->add(999);

        self::assertSame(
            [
                'Men',
                'Sale',
            ],
            $this->names($categories),
        );
    }

    public function testMorphToManyPivotReadAndWrite(): void
    {
        $product = $this->modelsManager->fetchById(
            class: PivotProduct::class,
            id: 1,
        );

        self::assertInstanceOf(Relation::class, $product->labels);

        $existing = $product->labels->pivotFor(12);

        self::assertInstanceOf(PivotLabelable::class, $existing);
        self::assertSame(5, $existing->weight);
        self::assertSame(PivotProduct::class, $existing->labelableType);

        $product->labels->sync(
            [
                10,
            ],
        );

        $product->labels->add(
            item: 10,
            pivot: [
                'weight' => 2,
            ],
        );

        (void) $this->modelsManager->save($product);

        $labels = $this->labelsOf(1);

        self::assertSame(
            [
                'Men',
            ],
            $this->names($labels),
        );

        $pivot = $labels->pivotFor(10);

        self::assertInstanceOf(PivotLabelable::class, $pivot);
        self::assertNotNull($pivot->id);
        self::assertSame(2, $pivot->weight);
        self::assertSame(PivotProduct::class, $pivot->labelableType);
        self::assertSame(1, $pivot->labelableId);
    }

    public function testMorphToManyEagerLoadsPivots(): void
    {
        /** @var list<PivotProduct> $products */
        $products = \iterator_to_array($this->modelsManager->findAll(
            class: PivotProduct::class,
            with: [
                'labels' => null,
            ],
        ), preserve_keys: false);

        $weights = [];

        foreach ($products as $product) {
            self::assertInstanceOf(Relation::class, $product->labels);

            foreach ($product->labels as $label) {
                $pivot = $product->labels->pivotFor($label);

                self::assertInstanceOf(PivotLabelable::class, $pivot);

                $weights[$product->name . '/' . $label->name] = $pivot->weight;
            }
        }

        self::assertSame(
            [
                'Shirt/New' => 5,
            ],
            $weights,
        );
    }

    /**
     * @param iterable<PivotProduct> $products
     * @return list<string>
     */
    private function productNames(
        iterable $products,
    ): array {
        $names = [];

        foreach ($products as $product) {
            $names[] = $product->name;
        }

        \sort($names);

        return $names;
    }

    /**
     * @param \Closure(Relation<object>): Relation<object> $constraint
     * @return array<string, list<string>>
     */
    private function eagerCategoryNames(
        string $relation,
        \Closure $constraint,
        bool $sorted = true,
    ): array {
        /** @var list<PivotProduct> $products */
        $products = \iterator_to_array($this->modelsManager->findAll(
            class: PivotProduct::class,
            with: [
                $relation => $constraint,
            ],
        ), preserve_keys: false);

        $names = [];

        foreach ($products as $product) {
            $categories = $relation === 'labels'
                ? $product->labels
                : $product->categories;

            self::assertInstanceOf(Relation::class, $categories);

            $names[$product->name] = $sorted
                ? $this->names($categories)
                : $this->orderedNames($categories);
        }

        \ksort($names);

        return $names;
    }

    /**
     * @param iterable<object> $categories
     * @return list<string>
     */
    private function orderedNames(
        iterable $categories,
    ): array {
        $names = [];

        foreach ($categories as $category) {
            self::assertInstanceOf(PivotCategory::class, $category);

            $names[] = $category->name;
        }

        return $names;
    }

    private function linkNewToShirt(): void
    {
        $this->seedCategoryProduct(
            productId: 1,
            categoryId: 12,
            sort: 0,
            priority: 1,
            note: null,
        );
    }

    public function testOrderByPivotOrdersALazyRelation(): void
    {
        $this->linkNewToShirt();

        self::assertSame(
            [
                'Sale',
                'Men',
                'New',
            ],
            $this->orderedNames(
                $this->categoriesOf(1)->orderByPivot(
                    column: 'sort',
                    direction: 'DESC',
                ),
            ),
        );
    }

    public function testOrderByPivotOrdersAnEagerRelation(): void
    {
        $this->linkNewToShirt();

        self::assertSame(
            [
                'Hat' => [
                    'New',
                ],
                'Shirt' => [
                    'New',
                    'Men',
                    'Sale',
                ],
            ],
            $this->eagerCategoryNames(
                relation: 'categories',
                constraint: static fn (Relation $categories): Relation => $categories->orderByPivot(
                    column: 'sort',
                ),
                sorted: false,
            ),
        );
    }

    public function testOrderByPivotKeepsCallOrderWithOrderBy(): void
    {
        $this->linkNewToShirt();

        $expected = [
            'Sale',
            'New',
            'Men',
        ];

        self::assertSame(
            $expected,
            $this->orderedNames(
                $this->categoriesOf(1)
                    ->orderByPivot(
                        column: 'priority',
                    )
                    ->orderBy(
                        column: 'name',
                        direction: 'DESC',
                    ),
            ),
        );

        self::assertSame(
            [
                'Hat' => [
                    'New',
                ],
                'Shirt' => $expected,
            ],
            $this->eagerCategoryNames(
                relation: 'categories',
                constraint: static fn (Relation $categories): Relation => $categories
                    ->orderByPivot(
                        column: 'priority',
                    )
                    ->orderBy(
                        column: 'name',
                        direction: 'DESC',
                    ),
                sorted: false,
            ),
        );
    }

    public function testOrderByPivotWithLimitAndWherePivotOnAnEagerRelation(): void
    {
        $this->linkNewToShirt();

        self::assertSame(
            [
                'Hat' => [
                    'New',
                ],
                'Shirt' => [
                    'Sale',
                ],
            ],
            $this->eagerCategoryNames(
                relation: 'categories',
                constraint: static fn (Relation $categories): Relation => $categories
                    ->orderByPivot(
                        column: 'sort',
                        direction: 'DESC',
                    )
                    ->page(
                        limit: 1,
                    ),
                sorted: false,
            ),
        );

        self::assertSame(
            [
                'Hat' => [],
                'Shirt' => [
                    'Sale',
                    'New',
                ],
            ],
            $this->eagerCategoryNames(
                relation: 'categories',
                constraint: static fn (Relation $categories): Relation => $categories
                    ->wherePivotIn(
                        column: 'priority',
                        values: [
                            1,
                        ],
                    )
                    ->orderByPivot(
                        column: 'sort',
                        direction: 'DESC',
                    ),
                sorted: false,
            ),
        );
    }

    public function testOrderByPivotOnMorphToManyLazyAndEager(): void
    {
        foreach (
            [
                10 => 1,
                11 => 9,
            ] as $categoryId => $weight
        ) {
            $this->connection->insert(
                table: 'pivot_labelables',
            )
                ->set(column: 'labelable_type', value: PivotProduct::class)
                ->set(column: 'labelable_id', value: 1)
                ->set(column: 'category_id', value: $categoryId)
                ->set(column: 'weight', value: $weight)
                ->execute();
        }

        $expected = [
            'Sale',
            'New',
            'Men',
        ];

        self::assertSame(
            $expected,
            $this->orderedNames(
                $this->labelsOf(1)->orderByPivot(
                    column: 'weight',
                    direction: 'DESC',
                ),
            ),
        );

        self::assertSame(
            [
                'Hat' => [],
                'Shirt' => $expected,
            ],
            $this->eagerCategoryNames(
                relation: 'labels',
                constraint: static fn (Relation $labels): Relation => $labels->orderByPivot(
                    column: 'weight',
                    direction: 'DESC',
                ),
                sorted: false,
            ),
        );
    }

    public function testWherePivotFiltersALazyRelation(): void
    {
        $categories = $this->categoriesOf(1)->wherePivot(
            column: 'priority',
            value: 2,
        );

        self::assertSame(
            [
                'Men',
            ],
            $this->names($categories),
        );

        self::assertSame(1, $categories->count());
    }

    public function testWherePivotFiltersAnEagerRelation(): void
    {
        self::assertSame(
            [
                'Hat' => [
                    'New',
                ],
                'Shirt' => [
                    'Men',
                ],
            ],
            $this->eagerCategoryNames(
                relation: 'categories',
                constraint: static fn (Relation $categories): Relation => $categories->wherePivot(
                    column: 'priority',
                    value: 2,
                    operator: '>=',
                ),
            ),
        );
    }

    public function testPivotConditionsAreOneGroupAndedWithTheOtherConditionsWhenLazy(): void
    {
        $categories = $this->categoriesOf(1)
            ->where('pivot_categories.name', 'Men')
            ->wherePivot(
                column: 'priority',
                value: 5,
            )
            ->orWherePivot(
                column: 'priority',
                value: 1,
            );

        self::assertSame([], $this->names($categories));
    }

    public function testPivotConditionsAreOneGroupAndedWithTheOtherConditionsWhenEager(): void
    {
        self::assertSame(
            [
                'Hat' => [],
                'Shirt' => [],
            ],
            $this->eagerCategoryNames(
                relation: 'categories',
                constraint: static fn (Relation $categories): Relation => $categories
                    ->where('pivot_categories.name', 'Men')
                    ->wherePivot(
                        column: 'priority',
                        value: 5,
                    )
                    ->orWherePivot(
                        column: 'priority',
                        value: 1,
                    ),
            ),
        );
    }

    public function testWherePivotInAndNotIn(): void
    {
        self::assertSame(
            [
                'Sale',
            ],
            $this->names(
                $this->categoriesOf(1)->wherePivotIn(
                    column: 'priority',
                    values: [
                        1,
                        3,
                    ],
                ),
            ),
        );

        self::assertSame(
            [
                'Men',
            ],
            $this->names(
                $this->categoriesOf(1)->wherePivotNotIn(
                    column: 'priority',
                    values: [
                        1,
                    ],
                ),
            ),
        );
    }

    public function testWherePivotNullAndNotNull(): void
    {
        self::assertSame(
            [
                'Sale',
            ],
            $this->names(
                $this->categoriesOf(1)->wherePivotNull(
                    column: 'note',
                ),
            ),
        );

        self::assertSame(
            [
                'Men',
            ],
            $this->names(
                $this->categoriesOf(1)->wherePivotNotNull(
                    column: 'note',
                ),
            ),
        );
    }

    public function testWherePivotInsideWhereHas(): void
    {
        self::assertSame(
            [
                'Shirt',
            ],
            $this->productNames(
                $this->modelsManager
                    ->query(PivotProduct::class)
                    ->whereHas(
                        relationName: 'categories',
                        callback: static function (RelationSubqueryInterface $categories): void {
                            $categories->wherePivot(
                                column: 'note',
                                value: 'main',
                            );
                        },
                    ),
            ),
        );

        self::assertSame(
            [
                'Hat',
            ],
            $this->productNames(
                $this->modelsManager
                    ->query(PivotProduct::class)
                    ->whereHas(
                        relationName: 'categories',
                        callback: static function (RelationSubqueryInterface $categories): void {
                            $categories->wherePivotIn(
                                column: 'priority',
                                values: [
                                    3,
                                ],
                            );
                        },
                    ),
            ),
        );
    }

    public function testWherePivotInsideACountedWhereHas(): void
    {
        self::assertSame(
            [
                'Shirt',
            ],
            $this->productNames(
                $this->modelsManager
                    ->query(PivotProduct::class)
                    ->whereHas(
                        relationName: 'categories',
                        callback: static function (RelationSubqueryInterface $categories): void {
                            $categories->wherePivot(
                                column: 'priority',
                                value: 2,
                                operator: '<=',
                            );
                        },
                        count: 2,
                    ),
            ),
        );
    }

    public function testWherePivotOnMorphToMany(): void
    {
        self::assertSame(
            [
                'New',
            ],
            $this->names(
                $this->labelsOf(1)->wherePivot(
                    column: 'weight',
                    value: 5,
                ),
            ),
        );

        self::assertSame(
            [
                'Hat' => [],
                'Shirt' => [],
            ],
            $this->eagerCategoryNames(
                relation: 'labels',
                constraint: static fn (Relation $labels): Relation => $labels->wherePivot(
                    column: 'weight',
                    value: 6,
                ),
            ),
        );

        self::assertSame(
            [
                'Shirt',
            ],
            $this->productNames(
                $this->modelsManager
                    ->query(PivotProduct::class)
                    ->whereHas(
                        relationName: 'labels',
                        callback: static function (RelationSubqueryInterface $labels): void {
                            $labels->wherePivotNotNull(
                                column: 'weight',
                            );
                        },
                    ),
            ),
        );
    }

    public function testSyncReplacesTheFullSetIncludingRowsHiddenByPivotConditions(): void
    {
        /** @var list<PivotProduct> $products */
        $products = \iterator_to_array($this->modelsManager->findAll(
            class: PivotProduct::class,
            criteria: static function (SelectStatementInterface $statement): void {
                $statement->where('id', 1);
            },
            with: [
                'categories' => static fn (Relation $categories): Relation => $categories->wherePivot(
                    column: 'priority',
                    value: 2,
                ),
            ],
        ), preserve_keys: false);

        $product = $products[0];

        self::assertInstanceOf(Relation::class, $product->categories);
        self::assertSame(
            [
                'Men',
            ],
            $this->names($product->categories),
        );

        $hidden = $product->categories->pivotFor(11);

        self::assertInstanceOf(PivotCategoryProduct::class, $hidden);
        self::assertSame(2, $hidden->sort);

        $product->categories->sync(
            [
                12,
            ],
        );

        (void) $this->modelsManager->save($product);

        self::assertSame(
            [
                'New',
            ],
            $this->names($this->categoriesOf(1)),
        );
    }

    public function testPivotEagerLoadGivesTheSameResultWhenEveryKeyListIsSplit(): void
    {
        $shapes = [];

        foreach (
            [
                1000,
                1,
            ] as $keyListSize
        ) {
            $shape = [];

            $products = $this->modelsManager->findAll(
                class: PivotProduct::class,
                with: [
                    'categories' => null,
                    'labels' => null,
                ],
                keyListSize: $keyListSize,
            );

            foreach ($products as $product) {
                self::assertInstanceOf(Relation::class, $product->categories);
                self::assertInstanceOf(Relation::class, $product->labels);

                $shape[$product->name] = [
                    $this->names($product->categories),
                    $this->names($product->labels),
                ];
            }

            \ksort($shape);

            $shapes[] = $shape;
        }

        self::assertSame($shapes[0], $shapes[1]);
        self::assertSame(
            [
                'Hat' => [
                    [
                        'New',
                    ],
                    [],
                ],
                'Shirt' => [
                    [
                        'Men',
                        'Sale',
                    ],
                    [
                        'New',
                    ],
                ],
            ],
            $shapes[1],
        );
    }
}
