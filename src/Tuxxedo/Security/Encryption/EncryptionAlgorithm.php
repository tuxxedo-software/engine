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

use Tuxxedo\Security\Crypto\Aead\AesGcm;
use Tuxxedo\Security\Crypto\Aead\XChaCha20Poly1305;

enum EncryptionAlgorithm: int
{
    case XCHACHA20_POLY1305 = 1;
    case AES_256_GCM = 2;

    /**
     * @return positive-int
     */
    public function nonceLength(): int
    {
        return match ($this) {
            self::XCHACHA20_POLY1305 => XChaCha20Poly1305::NONCE_LENGTH,
            self::AES_256_GCM => AesGcm::NONCE_LENGTH,
        };
    }
}
