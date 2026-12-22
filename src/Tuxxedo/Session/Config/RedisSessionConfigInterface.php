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
use Tuxxedo\Session\SessionTransport;

interface RedisSessionConfigInterface
{
    public string $namespace {
        get;
    }

    public int $lifetime {
        get;
    }

    public int $grace {
        get;
    }

    public SessionTransport $transport {
        get;
    }

    public string $name {
        get;
    }

    public string $host {
        get;
    }

    public int $port {
        get;
    }

    public int $database {
        get;
    }

    public ?string $username {
        get;
    }

    public ?string $password {
        get;
    }

    public float $timeout {
        get;
    }

    public bool $persistent {
        get;
    }

    public bool $tls {
        get;
    }

    public bool $tlsVerifyPeer {
        get;
    }

    public string $path {
        get;
    }

    public string $domain {
        get;
    }

    public bool $httpOnly {
        get;
    }

    public bool $secure {
        get;
    }

    public SameSite $sameSite {
        get;
    }
}
