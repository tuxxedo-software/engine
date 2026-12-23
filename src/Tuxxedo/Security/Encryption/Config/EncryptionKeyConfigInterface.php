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

namespace Tuxxedo\Security\Encryption\Config;

use Tuxxedo\Security\Encryption\EncryptionAlgorithm;

interface EncryptionKeyConfigInterface
{
    public int $id {
        get;
    }

    public string $key {
        get;
    }

    public EncryptionAlgorithm $algorithm {
        get;
    }
}
