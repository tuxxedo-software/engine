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

use Fixture\Model\UniqueKey\UniqueKeyPage;
use Fixture\Model\UniqueKey\UniqueKeySite;
use Tuxxedo\Model\Relation;
use Tuxxedo\Model\RelationSubqueryInterface;
use Tuxxedo\Model\ValidationScope;

abstract class AbstractUniqueKeyRelationsIntegrationTestCase extends AbstractModelIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->modelsManager->createTable(
            modelClass: UniqueKeySite::class,
        )->execute();

        $this->modelsManager->createTable(
            modelClass: UniqueKeyPage::class,
        )->execute();

        foreach (
            [
                1 => 'Tenant one docs',
                2 => 'Tenant two docs',
            ] as $tenantId => $name
        ) {
            $this->connection->insert(
                table: 'unique_key_sites',
            )
                ->set(column: 'tenant_id', value: $tenantId)
                ->set(column: 'slug', value: 'docs')
                ->set(column: 'name', value: $name)
                ->execute();
        }

        foreach (
            [
                [
                    1,
                    'Intro',
                ],
                [
                    1,
                    'Setup',
                ],
                [
                    2,
                    'Other',
                ],
            ] as [$tenantId, $title]
        ) {
            $this->connection->insert(
                table: 'unique_key_pages',
            )
                ->set(column: 'tenant_id', value: $tenantId)
                ->set(column: 'site_slug', value: 'docs')
                ->set(column: 'title', value: $title)
                ->execute();
        }
    }

    /**
     * @param iterable<UniqueKeyPage> $pages
     * @return list<string>
     */
    private function titles(
        iterable $pages,
    ): array {
        $titles = [];

        foreach ($pages as $page) {
            $titles[] = $page->title;
        }

        \sort($titles);

        return $titles;
    }

    private function site(
        int $tenantId,
    ): UniqueKeySite {
        $site = $this->modelsManager
            ->query(UniqueKeySite::class)
            ->where('tenant_id', $tenantId)
            ->first();

        self::assertInstanceOf(UniqueKeySite::class, $site);

        return $site;
    }

    public function testHasManyLoadsLazilyByTheUniqueKey(): void
    {
        $pages = $this->site(1)->pages;

        self::assertInstanceOf(Relation::class, $pages);
        self::assertSame(
            [
                'Intro',
                'Setup',
            ],
            $this->titles($pages),
        );
    }

    public function testHasManyLoadsEagerlyByTheUniqueKey(): void
    {
        $titles = [];

        $sites = $this->modelsManager->findAll(
            class: UniqueKeySite::class,
            with: [
                'pages' => null,
            ],
        );

        foreach ($sites as $site) {
            self::assertInstanceOf(Relation::class, $site->pages);
            self::assertTrue($site->pages->isMaterialized());

            $titles[$site->tenantId] = $this->titles($site->pages);
        }

        \ksort($titles);

        self::assertSame(
            [
                1 => [
                    'Intro',
                    'Setup',
                ],
                2 => [
                    'Other',
                ],
            ],
            $titles,
        );
    }

    public function testWhereHasMatchesByTheUniqueKey(): void
    {
        $sites = \iterator_to_array(
            $this->modelsManager
                ->query(UniqueKeySite::class)
                ->whereHas(
                    relationName: 'pages',
                    callback: static function (RelationSubqueryInterface $pages): void {
                        $pages->where('unique_key_pages.title', 'Other');
                    },
                ),
            preserve_keys: false,
        );

        self::assertCount(1, $sites);
        self::assertSame(2, $sites[0]->tenantId);
    }

    public function testBelongsToLoadsTheParentByTheUniqueKey(): void
    {
        $page = $this->modelsManager
            ->query(UniqueKeyPage::class)
            ->where('title', 'Other')
            ->first();

        self::assertInstanceOf(UniqueKeyPage::class, $page);
        self::assertInstanceOf(UniqueKeySite::class, $page->site);
        self::assertSame('Tenant two docs', $page->site->name);
    }

    public function testSavingChildrenThroughTheParentFillsTheUniqueKeyColumns(): void
    {
        $site = new UniqueKeySite();
        $site->tenantId = 3;
        $site->slug = 'blog';
        $site->name = 'Tenant three blog';
        $site->pages = Relation::createFromBuilder(
            loaderBuilder: static fn (array $criteria, array $orderBy, ?int $limit, ?int $offset): iterable => [],
            countBuilder: static fn (array $criteria): int => 0,
            modelClass: UniqueKeyPage::class,
        );

        $page = new UniqueKeyPage();
        $page->title = 'Hello';

        $site->pages->add($page);

        (void) $this->modelsManager->save(
            model: $site,
            scope: ValidationScope::AGGREGATE,
        );

        $pages = $this->site(3)->pages;

        self::assertSame(3, $page->tenantId);
        self::assertSame('blog', $page->siteSlug);
        self::assertInstanceOf(Relation::class, $pages);
        self::assertSame(
            [
                'Hello',
            ],
            $this->titles($pages),
        );
    }
}
