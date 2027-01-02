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

namespace Integration\Redis;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Support\Redis\RedisServerProbe;
use Support\Redis\RedisTestEnv;
use Tuxxedo\Redis\Redis;
use Tuxxedo\Redis\RedisException;
use Tuxxedo\Temporal\Duration;

#[RequiresPhpExtension('redis')]
class RedisIntegrationTest extends TestCase
{
    private Redis $redis;
    private string $prefix;

    protected function setUp(): void
    {
        $reason = RedisServerProbe::unavailableReason();

        if ($reason !== null) {
            self::markTestSkipped($reason);
        }

        $this->prefix = 'tuxxedo-test-' . \bin2hex(\random_bytes(6)) . ':';
        $this->redis = $this->createRedis();
    }

    protected function tearDown(): void
    {
        if (!isset($this->redis)) {
            return;
        }

        foreach ($this->redis->scan($this->prefix . '*') as $keys) {
            $this->redis->unlink(...$keys);
        }
    }

    private function createRedis(
        int $database = 0,
        bool $persistent = false,
    ): Redis {
        return new Redis(
            host: RedisTestEnv::host(),
            port: RedisTestEnv::port(),
            database: $database,
            persistent: $persistent,
        );
    }

    private function raw(): \Redis
    {
        $redis = new \Redis();

        $redis->connect(
            host: RedisTestEnv::host(),
            port: RedisTestEnv::port(),
        );

        return $redis;
    }

    public function testSetAndGetRoundTrips(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::assertSame('Kalle', $this->redis->get($this->prefix . 'name'));
    }

    public function testGetReturnsNullForMissingKey(): void
    {
        self::assertNull($this->redis->get($this->prefix . 'missing'));
    }

    public function testExistsReflectsPresence(): void
    {
        self::assertFalse($this->redis->exists($this->prefix . 'name'));

        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::assertTrue($this->redis->exists($this->prefix . 'name'));
    }

    public function testSetWithTtlSetsMillisecondExpiry(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
            ttl: Duration::fromSeconds(60),
        );

        $ttl = $this->raw()->pttl($this->prefix . 'name');

        self::assertIsInt($ttl);
        self::assertGreaterThan(0, $ttl);
        self::assertLessThanOrEqual(60_000, $ttl);
    }

    public function testSetWithLongTtlFallsBackToSeconds(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
            ttl: Duration::fromMinutes(60 * 24 * 30),
        );

        $ttl = $this->raw()->ttl($this->prefix . 'name');

        self::assertIsInt($ttl);
        self::assertGreaterThan(60 * 60 * 24 * 29, $ttl);
    }

    public function testSetRejectsZeroTtl(): void
    {
        self::expectException(RedisException::class);
        self::expectExceptionMessage('the duration must be positive');

        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
            ttl: Duration::fromSeconds(0),
        );
    }

    public function testAddOnlyWritesAbsentKey(): void
    {
        self::assertTrue(
            $this->redis->add(
                key: $this->prefix . 'name',
                value: 'Kalle',
            ),
        );

        self::assertFalse(
            $this->redis->add(
                key: $this->prefix . 'name',
                value: 'Other',
            ),
        );

        self::assertSame('Kalle', $this->redis->get($this->prefix . 'name'));
    }

    public function testAddWithTtlSetsExpiry(): void
    {
        $added = $this->redis->add(
            key: $this->prefix . 'name',
            value: 'Kalle',
            ttl: Duration::fromSeconds(60),
        );

        $ttl = $this->raw()->pttl($this->prefix . 'name');

        self::assertTrue($added);
        self::assertIsInt($ttl);
        self::assertGreaterThan(0, $ttl);
    }

    public function testIncrementWithoutTtlCountsUp(): void
    {
        self::assertSame(
            1,
            $this->redis->increment(
                key: $this->prefix . 'counter',
                by: 1,
            ),
        );

        self::assertSame(
            3,
            $this->redis->increment(
                key: $this->prefix . 'counter',
                by: 2,
            ),
        );

        self::assertSame(-1, $this->raw()->ttl($this->prefix . 'counter'));
    }

    public function testIncrementWithTtlSetsExpiryOnCreate(): void
    {
        $first = $this->redis->increment(
            key: $this->prefix . 'counter',
            by: 1,
            ttl: Duration::fromSeconds(60),
        );

        $second = $this->redis->increment(
            key: $this->prefix . 'counter',
            by: 4,
            ttl: Duration::fromSeconds(60),
        );

        $ttl = $this->raw()->pttl($this->prefix . 'counter');

        self::assertSame(1, $first);
        self::assertSame(5, $second);
        self::assertIsInt($ttl);
        self::assertGreaterThan(0, $ttl);
    }

    public function testIncrementOnNonIntegerThrows(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::expectException(RedisException::class);
        self::expectExceptionMessage('INCRBY');

        $this->redis->increment(
            key: $this->prefix . 'name',
            by: 1,
        );
    }

    public function testIncrementWithTtlOnNonIntegerThrows(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::expectException(RedisException::class);

        $this->redis->increment(
            key: $this->prefix . 'name',
            by: 1,
            ttl: Duration::fromSeconds(60),
        );
    }

    public function testExpireSetsTtlOnExistingKey(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        $expired = $this->redis->expire(
            key: $this->prefix . 'name',
            ttl: Duration::fromSeconds(30),
        );

        $ttl = $this->raw()->pttl($this->prefix . 'name');

        self::assertTrue($expired);
        self::assertIsInt($ttl);
        self::assertGreaterThan(0, $ttl);
        self::assertLessThanOrEqual(30_000, $ttl);
    }

    public function testExpireWithLongTtlFallsBackToSeconds(): void
    {
        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        $expired = $this->redis->expire(
            key: $this->prefix . 'name',
            ttl: Duration::fromMinutes(60 * 24 * 30),
        );

        $ttl = $this->raw()->ttl($this->prefix . 'name');

        self::assertTrue($expired);
        self::assertSame(
            'Kalle',
            $this->redis->get($this->prefix . 'name'),
        );

        self::assertIsInt($ttl);
        self::assertGreaterThan(60 * 60 * 24 * 29, $ttl);
    }

    public function testExpireReportsMissingKey(): void
    {
        self::assertFalse(
            $this->redis->expire(
                key: $this->prefix . 'missing',
                ttl: Duration::fromSeconds(30),
            ),
        );
    }

    public function testExpireRejectsZeroTtl(): void
    {
        self::expectException(RedisException::class);

        $this->redis->expire(
            key: $this->prefix . 'name',
            ttl: Duration::fromSeconds(0),
        );
    }

    public function testUnlinkRemovesKeysAndReturnsCount(): void
    {
        $this->redis->set(
            key: $this->prefix . 'first',
            value: '1',
        );

        $this->redis->set(
            key: $this->prefix . 'second',
            value: '2',
        );

        $removed = $this->redis->unlink(
            $this->prefix . 'first',
            $this->prefix . 'second',
            $this->prefix . 'missing',
        );

        self::assertSame(2, $removed);
        self::assertFalse($this->redis->exists($this->prefix . 'first'));
        self::assertFalse($this->redis->exists($this->prefix . 'second'));
    }

    public function testUnlinkWithoutKeysReturnsZero(): void
    {
        self::assertSame(0, $this->redis->unlink());
    }

    public function testScanYieldsMatchingKeysInBatches(): void
    {
        $expected = [];

        foreach (\range(1, 5) as $index) {
            $key = $this->prefix . 'key-' . $index;

            $this->redis->set(
                key: $key,
                value: (string) $index,
            );

            $expected[] = $key;
        }

        $this->redis->set(
            key: 'tuxxedo-other-' . \bin2hex(\random_bytes(6)),
            value: 'ignored',
            ttl: Duration::fromSeconds(5),
        );

        $found = [];

        foreach ($this->redis->scan($this->prefix . '*', 2) as $keys) {
            self::assertNotSame([], $keys);

            $found = [
                ...$found,
                ...$keys,
            ];
        }

        \sort($expected);
        \sort($found);

        self::assertSame($expected, $found);
    }

    public function testScanYieldsNothingWithoutMatches(): void
    {
        $batches = \iterator_to_array(
            $this->redis->scan($this->prefix . 'none-*'),
            false,
        );

        self::assertSame([], $batches);
    }

    public function testConnectIsIdempotent(): void
    {
        $this->redis->connect();
        $this->redis->connect();

        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::assertTrue($this->redis->exists($this->prefix . 'name'));
    }

    public function testPersistentConnectionWorks(): void
    {
        $redis = $this->createRedis(
            persistent: true,
        );

        $redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::assertSame('Kalle', $this->redis->get($this->prefix . 'name'));
    }

    public function testPersistentConnectionsKeepTheirOwnDatabase(): void
    {
        $other = $this->createRedis(
            database: 1,
            persistent: true,
        );

        $other->set(
            key: $this->prefix . 'other',
            value: 'one',
        );

        $default = $this->createRedis(
            persistent: true,
        );

        $default->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        $otherExists = $other->exists($this->prefix . 'name');
        $removed = $other->unlink($this->prefix . 'other');

        self::assertSame('Kalle', $this->redis->get($this->prefix . 'name'));
        self::assertFalse($otherExists);
        self::assertSame(1, $removed);
    }

    public function testSelectsConfiguredDatabase(): void
    {
        $database = $this->createRedis(
            database: 1,
        );

        $this->redis->set(
            key: $this->prefix . 'name',
            value: 'Kalle',
        );

        self::assertFalse($database->exists($this->prefix . 'name'));
    }

    public function testUnknownDatabaseThrows(): void
    {
        $redis = $this->createRedis(
            database: 99,
        );

        self::expectException(RedisException::class);
        self::expectExceptionMessage('unable to select database 99');

        $redis->connect();
    }

    public function testTlsAgainstPlainServerThrows(): void
    {
        $redis = new Redis(
            host: RedisTestEnv::host(),
            port: RedisTestEnv::port(),
            timeout: 0.5,
            tls: true,
        );

        self::expectException(RedisException::class);
        self::expectExceptionMessage('Unable to connect to Redis at');

        $redis->connect();
    }

    public function testPasswordAgainstServerWithoutPasswordThrows(): void
    {
        $redis = new Redis(
            host: RedisTestEnv::host(),
            port: RedisTestEnv::port(),
            password: 'not-the-password',
        );

        self::expectException(RedisException::class);

        $redis->connect();
    }

    public function testUnknownUserThrows(): void
    {
        $redis = new Redis(
            host: RedisTestEnv::host(),
            port: RedisTestEnv::port(),
            username: 'tuxxedo-unknown-user',
            password: 'not-the-password',
        );

        self::expectException(RedisException::class);

        $redis->connect();
    }

    public function testUnreachableServerThrowsOnFirstCommand(): void
    {
        $redis = new Redis(
            host: RedisTestEnv::host(),
            port: 1,
            timeout: 0.5,
        );

        self::expectException(RedisException::class);
        self::expectExceptionMessage('Unable to connect to Redis at');

        $redis->get('name');
    }
}
