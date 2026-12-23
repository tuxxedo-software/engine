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

use Tuxxedo\Security\Crypto\Aead\AeadResult;
use Tuxxedo\Security\Crypto\Aead\AesGcm;
use Tuxxedo\Security\Crypto\Aead\XChaCha20Poly1305;
use Tuxxedo\Security\Crypto\Base64Url;
use Tuxxedo\Security\Crypto\CryptoException;
use Tuxxedo\Security\Encryption\Config\EncryptionConfigInterface;

class Encrypter implements EncrypterInterface
{
    final public const int VERSION = 1;
    final public const int HEADER_LENGTH = 6;
    final public const int TAG_LENGTH = 16;

    final public function __construct(
        public readonly KeyRingInterface $keyRing,
    ) {
    }

    /**
     * @throws EncryptionException
     */
    public static function createFromConfig(
        EncryptionConfigInterface $config,
    ): static {
        $keys = [];

        foreach ($config->keys as $key) {
            try {
                $material = Base64Url::decode($key->key);
            } catch (CryptoException) {
                throw EncryptionException::fromInvalidKeyEncoding(
                    id: $key->id,
                );
            }

            $keys[] = new Key(
                id: $key->id,
                material: $material,
                algorithm: $key->algorithm,
            );
        }

        return new static(
            keyRing: new KeyRing(
                current: $config->current,
                keys: $keys,
            ),
        );
    }

    public function encrypt(
        #[\SensitiveParameter] string $plaintext,
        string $purpose,
        string $context = '',
    ): string {
        $key = $this->keyRing->current;
        $derivedKey = self::deriveKey($key, $purpose);
        $header = self::header($key);
        $nonce = \random_bytes($key->algorithm->nonceLength());

        try {
            $result = self::seal(
                algorithm: $key->algorithm,
                key: $derivedKey,
                nonce: $nonce,
                plaintext: $plaintext,
                additionalData: self::additionalData($header, $purpose, $context),
            );
        } catch (CryptoException) {
            // @codeCoverageIgnoreStart
            throw EncryptionException::fromEncryptionFailed();
            // @codeCoverageIgnoreEnd
        }

        return $header . $nonce . $result->ciphertext . $result->tag;
    }

    public function decrypt(
        string $payload,
        string $purpose,
        string $context = '',
    ): string {
        $key = $this->keyForPayload($payload);
        $derivedKey = self::deriveKey($key, $purpose);
        $nonceLength = $key->algorithm->nonceLength();

        if (\strlen($payload) < self::HEADER_LENGTH + $nonceLength + self::TAG_LENGTH) {
            throw EncryptionException::fromMalformedPayload();
        }

        $header = \substr($payload, 0, self::HEADER_LENGTH);
        $nonce = \substr($payload, self::HEADER_LENGTH, $nonceLength);
        $ciphertext = \substr($payload, self::HEADER_LENGTH + $nonceLength, -self::TAG_LENGTH);
        $tag = \substr($payload, -self::TAG_LENGTH);

        try {
            return self::open(
                algorithm: $key->algorithm,
                key: $derivedKey,
                nonce: $nonce,
                ciphertext: $ciphertext,
                tag: $tag,
                additionalData: self::additionalData($header, $purpose, $context),
            );
        } catch (CryptoException) {
            throw EncryptionException::fromDecryptionFailed();
        }
    }

    public function needsReEncryption(
        string $payload,
    ): bool {
        return $this->keyForPayload($payload)->id !== $this->keyRing->current->id;
    }

    public function reEncrypt(
        string $payload,
        string $purpose,
        string $context = '',
    ): string {
        return $this->encrypt(
            plaintext: $this->decrypt(
                payload: $payload,
                purpose: $purpose,
                context: $context,
            ),
            purpose: $purpose,
            context: $context,
        );
    }

    /**
     * @throws EncryptionException
     */
    private function keyForPayload(
        string $payload,
    ): Key {
        if (\strlen($payload) < self::HEADER_LENGTH) {
            throw EncryptionException::fromMalformedPayload();
        }

        $version = \ord($payload[0]);

        if ($version !== self::VERSION) {
            throw EncryptionException::fromUnsupportedVersion(
                version: $version,
            );
        }

        $algorithmId = \ord($payload[1]);
        $algorithm = EncryptionAlgorithm::tryFrom($algorithmId);

        if ($algorithm === null) {
            throw EncryptionException::fromUnknownAlgorithm(
                id: $algorithmId,
            );
        }

        $id = (\ord($payload[2]) << 24) | (\ord($payload[3]) << 16) | (\ord($payload[4]) << 8) | \ord($payload[5]);
        $key = $this->keyRing->get($id);

        if ($key->algorithm !== $algorithm) {
            throw EncryptionException::fromKeyAlgorithmMismatch(
                id: $id,
            );
        }

        return $key;
    }

    /**
     * @throws EncryptionException
     */
    private static function deriveKey(
        Key $key,
        string $purpose,
    ): string {
        if ($purpose === '') {
            throw EncryptionException::fromEmptyPurpose();
        }

        return \hash_hkdf(
            algo: 'sha256',
            key: $key->material,
            length: Key::LENGTH,
            info: \chr($key->algorithm->value) . $purpose,
        );
    }

    private static function header(
        Key $key,
    ): string {
        return \chr(self::VERSION) . \chr($key->algorithm->value) . \pack('N', $key->id);
    }

    private static function additionalData(
        string $header,
        string $purpose,
        string $context,
    ): string {
        return $header . \pack('N', \strlen($purpose)) . $purpose . \pack('N', \strlen($context)) . $context;
    }

    /**
     * @throws CryptoException
     */
    private static function seal(
        EncryptionAlgorithm $algorithm,
        #[\SensitiveParameter] string $key,
        string $nonce,
        #[\SensitiveParameter] string $plaintext,
        string $additionalData,
    ): AeadResult {
        return match ($algorithm) {
            EncryptionAlgorithm::XCHACHA20_POLY1305 => XChaCha20Poly1305::encrypt(
                key: $key,
                nonce: $nonce,
                plaintext: $plaintext,
                additionalData: $additionalData,
            ),
            EncryptionAlgorithm::AES_256_GCM => AesGcm::encrypt(
                key: $key,
                nonce: $nonce,
                plaintext: $plaintext,
                additionalData: $additionalData,
            ),
        };
    }

    /**
     * @throws CryptoException
     */
    private static function open(
        EncryptionAlgorithm $algorithm,
        #[\SensitiveParameter] string $key,
        string $nonce,
        string $ciphertext,
        string $tag,
        string $additionalData,
    ): string {
        return match ($algorithm) {
            EncryptionAlgorithm::XCHACHA20_POLY1305 => XChaCha20Poly1305::decrypt(
                key: $key,
                nonce: $nonce,
                ciphertext: $ciphertext,
                tag: $tag,
                additionalData: $additionalData,
            ),
            EncryptionAlgorithm::AES_256_GCM => AesGcm::decrypt(
                key: $key,
                nonce: $nonce,
                ciphertext: $ciphertext,
                tag: $tag,
                additionalData: $additionalData,
            ),
        };
    }
}
