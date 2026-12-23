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

readonly class KeyRing implements KeyRingInterface
{
    public Key $current;

    /**
     * @var array<int, Key>
     */
    public array $keys;

    /**
     * @param list<Key> $keys
     *
     * @throws EncryptionException
     */
    public function __construct(
        int $current,
        array $keys,
    ) {
        $indexed = [];

        foreach ($keys as $key) {
            if (\array_key_exists($key->id, $indexed)) {
                throw EncryptionException::fromDuplicateKeyId(
                    id: $key->id,
                );
            }

            $indexed[$key->id] = $key;
        }

        if (!\array_key_exists($current, $indexed)) {
            throw EncryptionException::fromUnknownCurrentKey(
                id: $current,
            );
        }

        $this->keys = $indexed;
        $this->current = $indexed[$current];
    }

    public function get(
        int $id,
    ): Key {
        if (!\array_key_exists($id, $this->keys)) {
            throw EncryptionException::fromUnknownKeyId(
                id: $id,
            );
        }

        return $this->keys[$id];
    }
}
