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

namespace Tuxxedo\Uuid;

use Tuxxedo\Temporal\ClockInterface;
use Tuxxedo\Temporal\SystemClock;

class Ulid implements IdentifierInterface
{
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const string PATTERN = '/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD';

    public readonly string $value;

    /**
     * @throws UuidException
     */
    public function __construct(
        string $value,
    ) {
        $normalized = \strtoupper($value);

        if (\preg_match(self::PATTERN, $normalized) !== 1) {
            throw UuidException::fromInvalidUlidFormat(
                value: $value,
            );
        }

        $this->value = $normalized;
    }

    /**
     * @throws UuidException
     */
    public static function fromString(
        string $value,
    ): self {
        return new self(
            value: $value,
        );
    }

    /**
     * @throws UuidException
     */
    public static function fromBytes(
        string $bytes,
    ): self {
        if (\strlen($bytes) !== 16) {
            throw UuidException::fromInvalidUlidByteLength(
                actual: \strlen($bytes),
            );
        }

        $bits = '00';

        for ($i = 0; $i < 16; $i++) {
            $bits .= \str_pad(\decbin(\ord($bytes[$i])), 8, '0', \STR_PAD_LEFT);
        }

        $value = '';

        for ($i = 0; $i < 26; $i++) {
            $value .= self::ALPHABET[(int) \bindec(\substr($bits, $i * 5, 5))];
        }

        return new self(
            value: $value,
        );
    }

    public function toBytes(): string
    {
        $bits = '';

        for ($i = 0; $i < 26; $i++) {
            $index = \strpos(self::ALPHABET, $this->value[$i]);

            if ($index === false) {
                // @codeCoverageIgnoreStart
                throw UuidException::fromInvalidUlidFormat(
                    value: $this->value,
                );
                // @codeCoverageIgnoreEnd
            }

            $bits .= \str_pad(\decbin($index), 5, '0', \STR_PAD_LEFT);
        }

        $hex = '';

        for ($i = 0; $i < 32; $i++) {
            $hex .= \dechex((int) \bindec(\substr($bits, 2 + $i * 4, 4)));
        }

        return \pack('H*', $hex);
    }

    public static function generate(
        ?ClockInterface $clock = null,
    ): self {
        $now = ($clock ?? new SystemClock())->now();
        $unixMs = $now->toUnixTimestamp() * 1000 + (int) $now->dateTime->format(
            format: 'v',
        );

        $timePart = '';

        for ($i = 0; $i < 10; $i++) {
            $timePart = self::ALPHABET[$unixMs & 0x1f] . $timePart;
            $unixMs >>= 5;
        }

        $random = \random_bytes(10);
        $bits = '';

        for ($i = 0; $i < 10; $i++) {
            $bits .= \str_pad(\decbin(\ord($random[$i])), 8, '0', \STR_PAD_LEFT);
        }

        $randomPart = '';

        for ($i = 0; $i < 16; $i++) {
            $chunk = \substr($bits, $i * 5, 5);
            $randomPart .= self::ALPHABET[(int) \bindec($chunk)];
        }

        return new self(
            value: $timePart . $randomPart,
        );
    }

    public function equals(
        Ulid $other,
    ): bool {
        return $this->value === $other->value;
    }
}
