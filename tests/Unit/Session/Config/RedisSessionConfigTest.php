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

namespace Unit\Session\Config;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Http\SameSite;
use Tuxxedo\Session\Config\RedisSessionConfig;
use Tuxxedo\Session\SessionException;
use Tuxxedo\Session\SessionTransport;

class RedisSessionConfigTest extends TestCase
{
    public function testDefaults(): void
    {
        $config = new RedisSessionConfig();

        self::assertSame('session:', $config->namespace);
        self::assertSame(3600, $config->lifetime);
        self::assertSame(0, $config->grace);
        self::assertSame(SessionTransport::COOKIE, $config->transport);
        self::assertSame('session', $config->name);
        self::assertSame(SameSite::STRICT, $config->sameSite);
    }

    public function testRejectsEmptyNamespace(): void
    {
        self::expectException(SessionException::class);
        self::expectExceptionMessage('namespace must not be empty');

        new RedisSessionConfig(
            namespace: '',
        );
    }

    public function testRejectsNonPositiveLifetime(): void
    {
        self::expectException(SessionException::class);
        self::expectExceptionMessage('Invalid session lifetime 0');

        new RedisSessionConfig(
            lifetime: 0,
        );
    }

    public function testRejectsNegativeGrace(): void
    {
        self::expectException(SessionException::class);
        self::expectExceptionMessage('Invalid session grace window -1');

        new RedisSessionConfig(
            grace: -1,
        );
    }

    public function testRejectsNameThatIsNotAToken(): void
    {
        self::expectException(SessionException::class);
        self::expectExceptionMessage('Invalid session name');

        new RedisSessionConfig(
            name: "bad name\r\n",
        );
    }

    public function testRejectsSameSiteNoneWithoutSecure(): void
    {
        self::expectException(SessionException::class);

        new RedisSessionConfig(
            sameSite: SameSite::NONE,
        );
    }

    public function testAcceptsSameSiteNoneWithSecure(): void
    {
        $config = new RedisSessionConfig(
            secure: true,
            sameSite: SameSite::NONE,
        );

        self::assertSame(SameSite::NONE, $config->sameSite);
    }
}
