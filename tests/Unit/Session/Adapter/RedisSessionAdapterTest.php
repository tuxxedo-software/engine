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

namespace Unit\Session\Adapter;

use Fixture\Session\Color;
use Fixture\Session\Level;
use Fixture\Session\Stage;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Support\Redis\StubRedis;
use Tuxxedo\Redis\Redis;
use Tuxxedo\Session\Adapter\RedisSessionAdapter;
use Tuxxedo\Session\Config\RedisSessionConfig;
use Tuxxedo\Session\SessionException;

class RedisSessionAdapterTest extends TestCase
{
    private const string NAMESPACE = 'session:';
    private const string STORED_IDENTIFIER = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
    private const string UNKNOWN_IDENTIFIER = 'fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210';

    private StubRedis $redis;

    protected function setUp(): void
    {
        $this->redis = new StubRedis();
    }

    private function createAdapter(
        int $grace = 0,
    ): RedisSessionAdapter {
        return new RedisSessionAdapter(
            redis: $this->redis,
            config: new RedisSessionConfig(
                namespace: self::NAMESPACE,
                lifetime: 600,
                grace: $grace,
            ),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function storeSession(
        array $data,
    ): void {
        $this->redis->values[self::NAMESPACE . self::STORED_IDENTIFIER] = \serialize($data);
    }

    public function testStartsNewSessionWithoutIdentifier(): void
    {
        $adapter = $this->createAdapter()->load(null);

        self::assertFalse($adapter->isStarted());
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $adapter->getIdentifier());
        self::assertTrue($adapter->isStarted());
        self::assertSame([], $adapter->all());
        self::assertSame([], $this->redis->calls);
    }

    public function testLoadIgnoresMalformedIdentifier(): void
    {
        $adapter = $this->createAdapter()->load('../not-an-identifier*');

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $adapter->getIdentifier());
        self::assertSame([], $this->redis->calls);
    }

    public function testStartLoadsStoredSession(): void
    {
        $this->storeSession(
            data: [
                'name' => 'Kalle',
            ],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        self::assertSame(self::STORED_IDENTIFIER, $adapter->getIdentifier());
        self::assertSame('Kalle', $adapter->getRaw('name'));
    }

    public function testStartIsIdempotent(): void
    {
        $this->storeSession(
            data: [],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        $adapter->start();
        $adapter->start();

        self::assertSame(
            [
                'GET',
            ],
            $this->redis->calls,
        );
    }

    public function testStartWithUnknownIdentifierStartsNewSession(): void
    {
        $adapter = $this->createAdapter()->load(self::UNKNOWN_IDENTIFIER);

        self::assertNotSame(self::UNKNOWN_IDENTIFIER, $adapter->getIdentifier());
    }

    public function testStartThrowsOnInvalidPayload(): void
    {
        $this->redis->values[self::NAMESPACE . self::STORED_IDENTIFIER] = 'not-serialized';

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        self::expectException(SessionException::class);
        self::expectExceptionMessage('Unable to decode the stored session data');

        $adapter->start();
    }

    public function testStorageFailureThrowsSessionException(): void
    {
        $this->redis->failing = true;

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        self::expectException(SessionException::class);
        self::expectExceptionMessage('Session storage failed to start');

        $adapter->start();
    }

    public function testSaveWithoutIdentifierOrAccessReturnsNull(): void
    {
        $adapter = $this->createAdapter()->load(null);

        self::assertNull($adapter->save());
        self::assertSame([], $this->redis->calls);
    }

    public function testSaveWithoutAccessSlidesStoredSession(): void
    {
        $this->storeSession(
            data: [],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        self::assertSame(self::STORED_IDENTIFIER, $adapter->save());
        self::assertFalse($adapter->isStarted());
        self::assertSame(600, $this->redis->ttls[self::NAMESPACE . self::STORED_IDENTIFIER]->seconds);
    }

    public function testSaveWithoutAccessReturnsNullForUnknownSession(): void
    {
        $adapter = $this->createAdapter()->load(self::UNKNOWN_IDENTIFIER);

        self::assertNull($adapter->save());
    }

    public function testSaveWritesChangedSession(): void
    {
        $adapter = $this->createAdapter()->load(null);

        $adapter->set('name', 'Kalle');

        $identifier = $adapter->save();

        self::assertSame($adapter->getIdentifier(), $identifier);
        self::assertSame(
            \serialize(
                [
                    'name' => 'Kalle',
                ],
            ),
            $this->redis->values[self::NAMESPACE . $identifier],
        );

        self::assertSame(600, $this->redis->ttls[self::NAMESPACE . $identifier]->seconds);
    }

    public function testSaveWritesOnlyOncePerChange(): void
    {
        $adapter = $this->createAdapter()->load(null);

        $adapter->set('name', 'Kalle');

        $first = $adapter->save();
        $second = $adapter->save();

        self::assertSame($first, $second);
        self::assertSame(
            [
                'SET',
                'EXPIRE',
            ],
            $this->redis->calls,
        );
    }

    public function testSaveUnchangedNewSessionReturnsNull(): void
    {
        $adapter = $this->createAdapter()->load(null);

        self::assertFalse($adapter->has('name'));
        self::assertNull($adapter->save());
        self::assertSame([], $this->redis->values);
    }

    public function testSaveUnchangedStoredSessionSlidesExpiry(): void
    {
        $this->storeSession(
            data: [],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        self::assertFalse($adapter->has('name'));
        self::assertSame(self::STORED_IDENTIFIER, $adapter->save());
        self::assertSame(600, $this->redis->ttls[self::NAMESPACE . self::STORED_IDENTIFIER]->seconds);
    }

    public function testSaveUnchangedStoredSessionReturnsNullWhenItExpired(): void
    {
        $this->storeSession(
            data: [],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        self::assertFalse($adapter->has('name'));

        $this->redis->values = [];

        self::assertNull($adapter->save());
    }

    public function testStopRemovesStoredSession(): void
    {
        $this->storeSession(
            data: [
                'name' => 'Kalle',
            ],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        $adapter->stop();

        self::assertFalse($adapter->isStarted());
        self::assertSame([], $this->redis->values);
        self::assertNull($adapter->save());
    }

    public function testStopWithoutIdentifierSkipsStorage(): void
    {
        $adapter = $this->createAdapter()->load(null);

        $adapter->stop();

        self::assertSame([], $this->redis->calls);
    }

    public function testRestartStartsFreshSession(): void
    {
        $this->storeSession(
            data: [
                'name' => 'Kalle',
            ],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        $adapter->restart();

        self::assertTrue($adapter->isStarted());
        self::assertNotSame(self::STORED_IDENTIFIER, $adapter->getIdentifier());
        self::assertSame([], $adapter->all());
    }

    public function testUnsetClearsDataAndMarksChanged(): void
    {
        $this->storeSession(
            data: [
                'name' => 'Kalle',
            ],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        $adapter->unset();

        self::assertSame([], $adapter->all());
        self::assertSame(self::STORED_IDENTIFIER, $adapter->save());
        self::assertSame(\serialize([]), $this->redis->values[self::NAMESPACE . self::STORED_IDENTIFIER]);
    }

    public function testRegenerateIdentifierMovesDataAndUnlinksOldWithoutGrace(): void
    {
        $this->storeSession(
            data: [
                'name' => 'Kalle',
            ],
        );

        $adapter = $this->createAdapter()->load(self::STORED_IDENTIFIER);

        $adapter->regenerateIdentifier();

        $identifier = $adapter->getIdentifier();

        self::assertNotSame(self::STORED_IDENTIFIER, $identifier);
        self::assertArrayNotHasKey(self::NAMESPACE . self::STORED_IDENTIFIER, $this->redis->values);
        self::assertSame(
            \serialize(
                [
                    'name' => 'Kalle',
                ],
            ),
            $this->redis->values[self::NAMESPACE . $identifier],
        );
    }

    public function testRegenerateIdentifierKeepsOldSessionForGrace(): void
    {
        $this->storeSession(
            data: [
                'name' => 'Kalle',
            ],
        );

        $adapter = $this->createAdapter(
            grace: 30,
        )->load(self::STORED_IDENTIFIER);

        $adapter->regenerateIdentifier();

        self::assertArrayHasKey(self::NAMESPACE . self::STORED_IDENTIFIER, $this->redis->values);
        self::assertSame(30, $this->redis->ttls[self::NAMESPACE . self::STORED_IDENTIFIER]->seconds);
    }

    public function testRegenerateIdentifierWritesLaterChangesToNewIdentifierOnly(): void
    {
        $this->storeSession(
            data: [],
        );

        $adapter = $this->createAdapter(
            grace: 30,
        )->load(self::STORED_IDENTIFIER);

        $adapter->regenerateIdentifier();
        $adapter->set('user', 42);

        $identifier = $adapter->save();

        self::assertSame($adapter->getIdentifier(), $identifier);
        self::assertSame(\serialize([]), $this->redis->values[self::NAMESPACE . self::STORED_IDENTIFIER]);
        self::assertSame(
            \serialize(
                [
                    'user' => 42,
                ],
            ),
            $this->redis->values[self::NAMESPACE . $identifier],
        );
    }

    public function testRegenerateIdentifierRetriesOnCollision(): void
    {
        $this->redis->addFailures = 1;

        $adapter = $this->createAdapter()->load(null);

        $adapter->regenerateIdentifier();

        self::assertSame(
            [
                'ADD',
                'ADD',
            ],
            $this->redis->calls,
        );
    }

    public function testRegenerateIdentifierOnNewSessionLeavesNoOldKey(): void
    {
        $adapter = $this->createAdapter(
            grace: 30,
        )->load(null);

        $previous = $adapter->getIdentifier();

        $adapter->regenerateIdentifier();

        self::assertNotSame($previous, $adapter->getIdentifier());
        self::assertArrayNotHasKey(self::NAMESPACE . $previous, $this->redis->values);
        self::assertSame(
            [
                'ADD',
            ],
            $this->redis->calls,
        );
    }

    public function testSetStoresEnumName(): void
    {
        $adapter = $this->createAdapter()->load(null);

        $adapter->set('color', Color::RED);

        self::assertSame('RED', $adapter->getRaw('color'));
    }

    public function testSetStoresBackedEnumValue(): void
    {
        $adapter = $this->createAdapter()->load(null);

        $adapter->set('stage', Stage::SECOND_FACTOR);
        $adapter->set('level', Level::HIGH);

        self::assertSame('second_factor', $adapter->getRaw('stage'));
        self::assertSame(2, $adapter->getRaw('level'));
    }

    public function testHasAndRemove(): void
    {
        $adapter = $this->createAdapter()->load(null);

        $adapter->set('name', 'Kalle');

        self::assertTrue($adapter->has('name'));

        $adapter->remove('name');

        self::assertFalse($adapter->has('name'));
    }

    public function testGetRawReturnsDefaultForMissingName(): void
    {
        $adapter = $this->createAdapter()->load(null);

        self::assertSame('fallback', $adapter->getRaw('missing', 'fallback'));
    }

    #[RequiresPhpExtension('redis')]
    public function testCreateFromConfigBuildsAdapter(): void
    {
        $config = new RedisSessionConfig();
        $adapter = RedisSessionAdapter::createFromConfig($config);

        self::assertInstanceOf(Redis::class, $adapter->redis);
        self::assertSame($config, $adapter->config);
    }
}
