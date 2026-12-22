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
use Tuxxedo\Serializer\SerializerInputException;

class ZipReader
{
    private const int END_OF_DIRECTORY_SIZE = 22;
    private const int END_OF_DIRECTORY_SEARCH = 65557;
    private const int DIRECTORY_ENTRY_SIZE = 46;
    private const int LOCAL_HEADER_SIZE = 30;
    private const int CHUNK_SIZE = 8192;
    private const int LIMIT = 0xFFFFFFFF;
    private const int METHOD_STORE = 0;
    private const int METHOD_DEFLATE = 8;

    /**
     * @var array<string, array{method: int, crc: int, compressedSize: int, offset: int}>
     */
    private array $entries;

    /**
     * @param resource $stream
     *
     * @throws SerializerInputException
     */
    public function __construct(
        private readonly mixed $stream,
    ) {
        $this->entries = $this->readDirectory();
    }

    /**
     * @return array<string, array{method: int, crc: int, compressedSize: int, offset: int}>
     *
     * @throws SerializerInputException
     */
    private function readDirectory(): array
    {
        \fseek($this->stream, 0, \SEEK_END);

        $size = (int) \ftell($this->stream);

        if ($size < self::END_OF_DIRECTORY_SIZE) {
            throw SerializerInputException::fromXlsxNotZip();
        }

        $tailSize = \min($size, self::END_OF_DIRECTORY_SEARCH);

        \fseek($this->stream, $size - $tailSize);

        $tail = (string) \stream_get_contents($this->stream, $tailSize);
        $position = \strrpos($tail, "PK\x05\x06");

        if ($position === false || \strlen($tail) - $position < self::END_OF_DIRECTORY_SIZE) {
            throw SerializerInputException::fromXlsxNotZip();
        }

        $end = self::unpack(
            format: 'vdisk/vdirectoryDisk/vdiskEntries/ventries/VdirectorySize/VdirectoryOffset',
            bytes: \substr($tail, $position + 4, self::END_OF_DIRECTORY_SIZE - 4),
        );

        if ($end['entries'] === 0xFFFF || $end['directorySize'] === self::LIMIT || $end['directoryOffset'] === self::LIMIT) {
            throw SerializerInputException::fromXlsxZip64();
        }

        if ($end['disk'] !== 0 || $end['directoryDisk'] !== 0) {
            throw SerializerInputException::fromXlsxSplitZip();
        }

        \fseek($this->stream, $end['directoryOffset']);

        $directory = (string) \stream_get_contents($this->stream, $end['directorySize']);

        if (\strlen($directory) !== $end['directorySize']) {
            throw SerializerInputException::fromXlsxCorruptDirectory();
        }

        $entries = [];
        $position = 0;

        for ($index = 0; $index < $end['entries']; $index++) {
            if (\strlen($directory) - $position < self::DIRECTORY_ENTRY_SIZE || !\str_starts_with(\substr($directory, $position, 4), "PK\x01\x02")) {
                throw SerializerInputException::fromXlsxCorruptDirectory();
            }

            $entry = self::unpack(
                format: 'vmadeBy/vneeded/vflags/vmethod/vtime/vdate/Vcrc/VcompressedSize/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset',
                bytes: \substr($directory, $position + 4, self::DIRECTORY_ENTRY_SIZE - 4),
            );

            $name = \substr($directory, $position + self::DIRECTORY_ENTRY_SIZE, $entry['nameLength']);
            $position += self::DIRECTORY_ENTRY_SIZE + $entry['nameLength'] + $entry['extraLength'] + $entry['commentLength'];

            if (($entry['flags'] & 1) === 1) {
                throw SerializerInputException::fromXlsxEncryptedZip($name);
            }

            if ($entry['method'] !== self::METHOD_STORE && $entry['method'] !== self::METHOD_DEFLATE) {
                throw SerializerInputException::fromXlsxUnsupportedCompression(
                    name: $name,
                    method: $entry['method'],
                );
            }

            if ($entry['compressedSize'] === self::LIMIT || $entry['size'] === self::LIMIT || $entry['offset'] === self::LIMIT) {
                throw SerializerInputException::fromXlsxZip64();
            }

            $entries[$name] = [
                'method' => $entry['method'],
                'crc' => $entry['crc'],
                'compressedSize' => $entry['compressedSize'],
                'offset' => $entry['offset'],
            ];
        }

        return $entries;
    }

    /**
     * @return array<string, int>
     *
     * @throws SerializerInputException
     */
    private static function unpack(
        string $format,
        string $bytes,
    ): array {
        $values = @\unpack($format, $bytes);

        if (!\is_array($values)) {
            throw SerializerInputException::fromXlsxTruncatedHeader(); // @codeCoverageIgnore
        }

        $result = [];

        foreach ($values as $key => $value) {
            $result[(string) $key] = \is_int($value) ? $value : 0;
        }

        return $result;
    }

    public function has(
        string $name,
    ): bool {
        return \array_key_exists($name, $this->entries);
    }

    /**
     * @throws SerializerException
     * @throws SerializerInputException
     */
    public function contents(
        string $name,
    ): string {
        $contents = '';

        foreach ($this->chunks($name) as $chunk) {
            $contents .= $chunk;
        }

        return $contents;
    }

    /**
     * @param resource $target
     *
     * @throws SerializerException
     * @throws SerializerInputException
     */
    public function extract(
        string $name,
        mixed $target,
    ): void {
        foreach ($this->chunks($name) as $chunk) {
            \fwrite($target, $chunk);
        }
    }

    /**
     * @return \Generator<int, string>
     *
     * @throws SerializerException
     * @throws SerializerInputException
     */
    private function chunks(
        string $name,
    ): \Generator {
        $entry = $this->entries[$name] ?? throw SerializerInputException::fromXlsxMissingPart($name);

        \fseek($this->stream, $entry['offset']);

        $bytes = (string) \stream_get_contents($this->stream, self::LOCAL_HEADER_SIZE);

        if (\strlen($bytes) !== self::LOCAL_HEADER_SIZE || !\str_starts_with($bytes, "PK\x03\x04")) {
            throw SerializerInputException::fromXlsxCorruptLocalHeader($name);
        }

        $header = self::unpack(
            format: 'vneeded/vflags/vmethod/vtime/vdate/Vcrc/VcompressedSize/Vsize/vnameLength/vextraLength',
            bytes: \substr($bytes, 4),
        );

        \fseek($this->stream, $entry['offset'] + self::LOCAL_HEADER_SIZE + $header['nameLength'] + $header['extraLength']);

        $inflate = null;
        $hash = \hash_init('crc32b');
        $remaining = $entry['compressedSize'];

        if ($entry['method'] === self::METHOD_DEFLATE) {
            $inflate = \inflate_init(\ZLIB_ENCODING_RAW);

            if ($inflate === false) {
                throw SerializerException::fromXlsxCompression($name); // @codeCoverageIgnore
            }
        }

        while ($remaining > 0) {
            $chunk = \fread($this->stream, \min(self::CHUNK_SIZE, $remaining));

            if ($chunk === false || $chunk === '') {
                throw SerializerInputException::fromXlsxTruncatedPart($name);
            }

            $remaining -= \strlen($chunk);

            if ($inflate !== null) {
                $chunk = @\inflate_add($inflate, $chunk, \ZLIB_SYNC_FLUSH);

                if ($chunk === false) {
                    throw SerializerInputException::fromXlsxInvalidDeflate($name);
                }
            }

            if ($chunk !== '') {
                \hash_update($hash, $chunk);

                yield $chunk;
            }
        }

        if ((int) \hexdec(\hash_final($hash)) !== $entry['crc']) {
            throw SerializerInputException::fromXlsxChecksum($name);
        }
    }
}
