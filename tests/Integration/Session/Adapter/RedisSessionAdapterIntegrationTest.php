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

namespace Integration\Session\Adapter;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Support\Redis\RedisServerProbe;
use Support\Redis\RedisTestEnv;
use Tuxxedo\Session\Adapter\RedisSessionAdapter;
use Tuxxedo\Session\Config\RedisSessionConfig;
use Tuxxedo\Session\SessionException;

#[RequiresPhpExtension('redis')]
class RedisSessionAdapterIntegrationTest extends TestCase
{
    private string $namespace;
    private \Redis $raw;

    protected function setUp(): void
    {
        $reason = RedisServerProbe::unavailableReason();

        if ($reason !== null) {
            self::markTestSkipped($reason);
        }

        $this->namespace = 'tuxxedo-test-' . \bin2hex(\random_bytes(6)) . ':';
        $this->raw = new \Redis();

        $this->raw->connect(
            host: RedisTestEnv::host(),
            port: RedisTestEnv::port(),
        );
    }

    protected function tearDown(): void
    {
        if (!isset($this->raw)) {
            return;
        }

        $keys = $this->raw->keys($this->namespace . '*');

        if (\is_array($keys) && $keys !== []) {
            $this->raw->unlink($keys);
        }
    }

    private function createAdapter(
        int $grace = 0,
        ?int $port = null,
        int $lifetime = 600,
    ): RedisSessionAdapter {
        return RedisSessionAdapter::createFromConfig(
            new RedisSessionConfig(
                namespace: $this->namespace,
                lifetime: $lifetime,
                grace: $grace,
                host: RedisTestEnv::host(),
                port: $port ?? RedisTestEnv::port(),
                timeout: 0.5,
            ),
        );
    }

    public function testSessionRoundTripsAcrossRequests(): void
    {
        $first = $this->createAdapter()->load(null);

        $first->set('name', 'Kalle');

        $identifier = $first->save();

        self::assertNotNull($identifier);

        $second = $this->createAdapter()->load($identifier);

        self::assertSame('Kalle', $second->getRaw('name'));
        self::assertSame($identifier, $second->save());

        $ttl = $this->raw->ttl($this->namespace . $identifier);

        self::assertIsInt($ttl);
        self::assertGreaterThan(590, $ttl);
    }

    public function testSessionWithALifetimeBeyondTheMillisecondLimitSurvivesBeingExtended(): void
    {
        $lifetime = 60 * 60 * 24 * 30;

        $first = $this->createAdapter(
            lifetime: $lifetime,
        )->load(null);

        $first->set('cart', 3);

        $identifier = $first->save();

        self::assertNotNull($identifier);

        $second = $this->createAdapter(
            lifetime: $lifetime,
        )->load($identifier);

        self::assertSame($identifier, $second->save());

        $ttl = $this->raw->ttl($this->namespace . $identifier);

        self::assertIsInt($ttl);
        self::assertGreaterThan($lifetime - 60, $ttl);

        self::assertSame(
            3,
            $this->createAdapter(
                lifetime: $lifetime,
            )->load($identifier)->getRaw('cart'),
        );
    }

    public function testRegenerateIdentifierKeepsOldSessionForGrace(): void
    {
        $first = $this->createAdapter(
            grace: 30,
        )->load(null);

        $first->set('cart', 3);

        $previous = $first->save();

        self::assertNotNull($previous);

        $second = $this->createAdapter(
            grace: 30,
        )->load($previous);

        $second->regenerateIdentifier();
        $second->set('user', 42);

        $identifier = $second->save();
        $graceTtl = $this->raw->ttl($this->namespace . $previous);

        self::assertNotSame($previous, $identifier);
        self::assertIsInt($graceTtl);
        self::assertLessThanOrEqual(30, $graceTtl);
        self::assertGreaterThan(0, $graceTtl);
        self::assertSame(
            [
                'cart' => 3,
            ],
            $this->createAdapter()->load($previous)->all(),
        );
    }

    public function testStopRemovesStoredSession(): void
    {
        $first = $this->createAdapter()->load(null);

        $first->set('name', 'Kalle');

        $identifier = $first->save();

        self::assertNotNull($identifier);

        $this->createAdapter()->load($identifier)->stop();

        self::assertSame(0, $this->raw->exists($this->namespace . $identifier));
    }

    public function testUnreachableServerThrowsSessionException(): void
    {
        $adapter = $this->createAdapter(
            port: 1,
        )->load(null);

        $adapter->set('name', 'Kalle');

        self::expectException(SessionException::class);
        self::expectExceptionMessage('Session storage failed to save');

        $adapter->save();
    }
}
