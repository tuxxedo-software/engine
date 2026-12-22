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

namespace Tuxxedo\Session\Config;

use Tuxxedo\Http\SameSite;
use Tuxxedo\Session\SessionException;
use Tuxxedo\Session\SessionTransport;

readonly class RedisSessionConfig implements RedisSessionConfigInterface
{
    /**
     * @throws SessionException
     */
    public function __construct(
        public string $namespace = 'session:',
        public int $lifetime = 3600,
        public int $grace = 0,
        public SessionTransport $transport = SessionTransport::COOKIE,
        public string $name = 'session',
        public string $host = '127.0.0.1',
        public int $port = 6379,
        public int $database = 0,
        public ?string $username = null,
        #[\SensitiveParameter] public ?string $password = null,
        public float $timeout = 2.0,
        public bool $persistent = false,
        public bool $tls = false,
        public bool $tlsVerifyPeer = true,
        public string $path = '/',
        public string $domain = '',
        public bool $httpOnly = true,
        public bool $secure = false,
        public SameSite $sameSite = SameSite::STRICT,
    ) {
        if ($namespace === '') {
            throw SessionException::fromInvalidNamespace();
        }

        if ($lifetime <= 0) {
            throw SessionException::fromInvalidLifetime($lifetime);
        }

        if ($grace < 0) {
            throw SessionException::fromInvalidGrace($grace);
        }

        if (\preg_match('/\A[!#$%&\'*+\-.^_`|~0-9A-Za-z]+\z/', $name) !== 1) {
            throw SessionException::fromInvalidName($name);
        }

        if ($sameSite === SameSite::NONE && !$secure) {
            throw SessionException::fromSameSiteNoneRequiresSecure();
        }
    }
}
