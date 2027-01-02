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

namespace Integration\Cache\Driver\Apcu;

use Integration\Cache\Driver\AbstractCacheDriverIntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tuxxedo\Cache\CacheException;
use Tuxxedo\Cache\Driver\Apcu\ApcuCacheDriver;
use Tuxxedo\Cache\Driver\Apcu\Config\ApcuCacheDriverConfig;
use Tuxxedo\Cache\Driver\CacheDriverInterface;
use Tuxxedo\Container\Container;

#[RequiresPhpExtension('apcu')]
class ApcuCacheDriverIntegrationTest extends AbstractCacheDriverIntegrationTestCase
{
    protected function skipReason(): ?string
    {
        if (!\apcu_enabled()) {
            return 'APCu is disabled (set apc.enable_cli=1)';
        }

        return null;
    }

    protected function createDriver(
        string $namespace,
    ): CacheDriverInterface {
        return new ApcuCacheDriver(
            new ApcuCacheDriverConfig(
                namespace: $namespace,
            ),
        );
    }

    public function testCreateBuildsWorkingDriver(): void
    {
        $driver = ApcuCacheDriver::create(
            container: new Container(),
            config: new ApcuCacheDriverConfig(
                namespace: $this->namespace,
            ),
        );

        $this->cache->set(
            key: 'name',
            value: 'Kalle',
        );

        self::assertTrue($driver->exists('name'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNamespaces(): iterable
    {
        yield 'empty' => [
            '',
        ];

        yield 'no separator' => [
            'shop',
        ];

        yield 'only a separator' => [
            ':',
        ];

        yield 'nested' => [
            'shop:admin:',
        ];

        yield 'two separators' => [
            'shop::',
        ];

        yield 'space' => [
            'my shop:',
        ];
    }

    #[DataProvider('invalidNamespaces')]
    public function testConfigRejectsANamespaceThatCanPrefixAnother(
        string $namespace,
    ): void {
        self::expectException(CacheException::class);
        self::expectExceptionMessage('the namespace "' . $namespace . '" must be');

        new ApcuCacheDriverConfig(
            namespace: $namespace,
        );
    }

    public function testConfigAcceptsASingleSegmentNamespace(): void
    {
        self::assertSame(
            'shop-admin.v2_1:',
            (new ApcuCacheDriverConfig(
                namespace: 'shop-admin.v2_1:',
            ))->namespace,
        );
    }
}
