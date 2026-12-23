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

interface EncrypterInterface
{
    /**
     * @throws EncryptionException
     */
    public function encrypt(
        #[\SensitiveParameter] string $plaintext,
        string $purpose,
        string $context = '',
    ): string;

    /**
     * @throws EncryptionException
     */
    public function decrypt(
        string $payload,
        string $purpose,
        string $context = '',
    ): string;

    /**
     * @throws EncryptionException
     */
    public function needsReEncryption(
        string $payload,
    ): bool;

    /**
     * @throws EncryptionException
     */
    public function reEncrypt(
        string $payload,
        string $purpose,
        string $context = '',
    ): string;
}
