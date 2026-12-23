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

namespace Tuxxedo\Security\Encryption;

readonly class Key
{
    final public const int LENGTH = 32;
    final public const int MAX_ID = 0xFFFFFFFF;

    /**
     * @throws EncryptionException
     */
    public function __construct(
        public int $id,
        #[\SensitiveParameter] public string $material,
        public EncryptionAlgorithm $algorithm = EncryptionAlgorithm::XCHACHA20_POLY1305,
    ) {
        if ($id < 0 || $id > self::MAX_ID) {
            throw EncryptionException::fromInvalidKeyId(
                id: $id,
            );
        }

        $length = \strlen($material);

        if ($length !== self::LENGTH) {
            throw EncryptionException::fromInvalidKeyLength(
                id: $id,
                expectedBytes: self::LENGTH,
                actualBytes: $length,
            );
        }
    }
}
