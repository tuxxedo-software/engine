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

readonly class EncryptionConfig implements EncryptionConfigInterface
{
    /**
     * @param list<EncryptionKeyConfigInterface> $keys
     */
    public function __construct(
        public int $current,
        public array $keys,
    ) {
    }
}
