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

namespace Tuxxedo\Serializer\Xlsx;

use Tuxxedo\Serializer\SerializerException;

class ZipWriter
{
    private const int LIMIT = 0xFFFFFFFF;
    private const int VERSION = 20;
    private const int FLAGS = 0x0808;
    private const int METHOD_DEFLATE = 8;
    private const int DOS_TIME = 0;
    private const int DOS_DATE = 0x0021;

    private int $offset = 0;

    /**
     * @var list<array{name: string, crc: int, compressedSize: int, size: int, offset: int}>
     */
    private array $entries = [];

    private function emit(
        string $bytes,
    ): string {
        $this->offset += \strlen($bytes);

        return $bytes;
    }

    /**
     * @param iterable<string> $chunks
     * @return \Generator<int, string>
     *
     * @throws SerializerException
     */
    public function entry(
        string $name,
        iterable $chunks,
    ): \Generator {
        $offset = $this->offset;

        yield $this->emit(
            \pack(
                'VvvvvvVVVvv',
                0x04034B50,
                self::VERSION,
                self::FLAGS,
                self::METHOD_DEFLATE,
                self::DOS_TIME,
                self::DOS_DATE,
                0,
                0,
                0,
                \strlen($name),
                0,
            ) . $name,
        );

        $deflate = \deflate_init(\ZLIB_ENCODING_RAW);
        $hash = \hash_init('crc32b');
        $size = 0;
        $compressedSize = 0;

        if ($deflate === false) {
            throw SerializerException::fromXlsxCompression($name); // @codeCoverageIgnore
        }

        foreach ($chunks as $chunk) {
            \hash_update($hash, $chunk);

            $size += \strlen($chunk);
            $compressed = \deflate_add($deflate, $chunk, \ZLIB_NO_FLUSH);

            if ($compressed === false) {
                throw SerializerException::fromXlsxCompression($name); // @codeCoverageIgnore
            }

            if ($compressed !== '') {
                $compressedSize += \strlen($compressed);

                yield $this->emit($compressed);
            }
        }

        $compressed = \deflate_add($deflate, '', \ZLIB_FINISH);

        if ($compressed === false) {
            throw SerializerException::fromXlsxCompression($name); // @codeCoverageIgnore
        }

        $compressedSize += \strlen($compressed);

        if ($size > self::LIMIT || $compressedSize > self::LIMIT || $offset > self::LIMIT) {
            throw SerializerException::fromXlsxTooLarge($name); // @codeCoverageIgnore
        }

        $crc = (int) \hexdec(\hash_final($hash));

        yield $this->emit(
            $compressed . \pack(
                'VVVV',
                0x08074B50,
                $crc,
                $compressedSize,
                $size,
            ),
        );

        $this->entries[] = [
            'name' => $name,
            'crc' => $crc,
            'compressedSize' => $compressedSize,
            'size' => $size,
            'offset' => $offset,
        ];
    }

    /**
     * @return \Generator<int, string>
     *
     * @throws SerializerException
     */
    public function finish(): \Generator
    {
        $start = $this->offset;
        $directory = '';

        if ($start > self::LIMIT) {
            throw SerializerException::fromXlsxTooLarge('the central directory'); // @codeCoverageIgnore
        }

        foreach ($this->entries as $entry) {
            $directory .= \pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                self::VERSION,
                self::VERSION,
                self::FLAGS,
                self::METHOD_DEFLATE,
                self::DOS_TIME,
                self::DOS_DATE,
                $entry['crc'],
                $entry['compressedSize'],
                $entry['size'],
                \strlen($entry['name']),
                0,
                0,
                0,
                0,
                0,
                $entry['offset'],
            ) . $entry['name'];
        }

        yield $this->emit(
            $directory . \pack(
                'VvvvvVVv',
                0x06054B50,
                0,
                0,
                \sizeof($this->entries),
                \sizeof($this->entries),
                \strlen($directory),
                $start,
                0,
            ),
        );
    }
}
