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

namespace Unit\Serializer\Xlsx;

use PHPUnit\Framework\TestCase;
use Tuxxedo\Serializer\SerializerInputException;
use Tuxxedo\Serializer\Xlsx\ZipReader;
use Tuxxedo\Serializer\Xlsx\ZipWriter;

class ZipTest extends TestCase
{
    /**
     * @return resource
     */
    private static function stream(
        string $bytes,
    ): mixed {
        $stream = \fopen('php://memory', 'r+');

        self::assertIsResource($stream);

        \fwrite($stream, $bytes);

        return $stream;
    }

    private static function archive(
        string $data,
        int $method = 0,
        int $flags = 0,
        ?int $crc = null,
        ?int $compressedSize = null,
        ?int $size = null,
        int $entries = 1,
        int $disk = 0,
        string $localSignature = "PK\x03\x04",
        string $directorySignature = "PK\x01\x02",
        ?int $directorySize = null,
    ): string {
        $name = 'part.xml';
        $crc ??= (int) \hexdec(\hash('crc32b', $data));
        $compressedSize ??= \strlen($data);
        $size ??= \strlen($data);

        $local = $localSignature . \pack('vvvvvVVVvv', 20, $flags, $method, 0, 0, $crc, $compressedSize, $size, \strlen($name), 0) . $name . $data;
        $directory = $directorySignature . \pack('vvvvvvVVVvvvvvVV', 20, 20, $flags, $method, 0, 0, $crc, $compressedSize, $size, \strlen($name), 0, 0, 0, 0, 0, 0) . $name;

        return $local . $directory . "PK\x05\x06" . \pack('vvvvVVv', $disk, 0, $entries, $entries, $directorySize ?? \strlen($directory), \strlen($local), 0);
    }

    public function testWrittenArchivesReadBack(): void
    {
        $writer = new ZipWriter();
        $bytes = '';

        foreach ($writer->entry('first.txt', ['Hello, ', '', 'world']) as $chunk) {
            $bytes .= $chunk;
        }

        foreach ($writer->entry('nested/empty.txt', []) as $chunk) {
            $bytes .= $chunk;
        }

        foreach ($writer->finish() as $chunk) {
            $bytes .= $chunk;
        }

        $reader = new ZipReader(self::stream($bytes));
        $target = self::stream('');

        $reader->extract('first.txt', $target);

        \rewind($target);

        self::assertTrue($reader->has('first.txt'));
        self::assertFalse($reader->has('missing.txt'));
        self::assertSame('Hello, world', $reader->contents('first.txt'));
        self::assertSame('', $reader->contents('nested/empty.txt'));
        self::assertSame('Hello, world', \stream_get_contents($target));
    }

    public function testLargeEntriesStreamCompressedChunks(): void
    {
        $data = \random_bytes(300_000);
        $writer = new ZipWriter();
        $chunks = [];

        foreach ($writer->entry('large.bin', \str_split($data, 50_000)) as $chunk) {
            $chunks[] = $chunk;
        }

        foreach ($writer->finish() as $chunk) {
            $chunks[] = $chunk;
        }

        self::assertGreaterThan(3, \sizeof($chunks));
        self::assertSame($data, (new ZipReader(self::stream(\implode('', $chunks))))->contents('large.bin'));
    }

    public function testStoredEntriesAreRead(): void
    {
        self::assertSame(
            '<part/>',
            (new ZipReader(self::stream(self::archive('<part/>'))))->contents('part.xml'),
        );
    }

    public function testMissingPartsThrow(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the part "other.xml" is missing');

        (new ZipReader(self::stream(self::archive('<part/>'))))->contents('other.xml');
    }

    public function testInputShorterThanTheEndRecordIsRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the input is not a ZIP archive');

        new ZipReader(self::stream('PK'));
    }

    public function testInputWithoutTheEndRecordIsRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the input is not a ZIP archive');

        new ZipReader(self::stream(\str_repeat('x', 64)));
    }

    public function testZip64ArchivesAreRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('ZIP64 archives are not supported');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    entries: 0xFFFF,
                ),
            ),
        );
    }

    public function testZip64EntriesAreRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('ZIP64 archives are not supported');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    size: 0xFFFFFFFF,
                ),
            ),
        );
    }

    public function testSplitArchivesAreRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('split ZIP archives are not supported');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    disk: 1,
                ),
            ),
        );
    }

    public function testTruncatedDirectoriesAreRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the ZIP central directory is corrupt');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    directorySize: 10_000,
                ),
            ),
        );
    }

    public function testCorruptDirectoriesAreRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the ZIP central directory is corrupt');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    directorySignature: 'XXXX',
                ),
            ),
        );
    }

    public function testEncryptedEntriesAreRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('"part.xml" is encrypted');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    flags: 1,
                ),
            ),
        );
    }

    public function testUnsupportedCompressionIsRejected(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('"part.xml" uses unsupported compression method 12');

        new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    method: 12,
                ),
            ),
        );
    }

    public function testCorruptLocalHeadersAreRejected(): void
    {
        $reader = new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    localSignature: 'XXXX',
                ),
            ),
        );

        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the ZIP header of "part.xml" is corrupt');

        $reader->contents('part.xml');
    }

    public function testTruncatedPartsAreRejected(): void
    {
        $reader = new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    compressedSize: 10_000,
                ),
            ),
        );

        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('"part.xml" is truncated');

        $reader->contents('part.xml');
    }

    public function testInvalidDeflateDataIsRejected(): void
    {
        $reader = new ZipReader(
            self::stream(
                self::archive(
                    data: "\xFF\xFF\xFF\xFF",
                    method: 8,
                ),
            ),
        );

        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('"part.xml" is not valid DEFLATE data');

        $reader->contents('part.xml');
    }

    public function testChecksumMismatchesAreRejected(): void
    {
        $reader = new ZipReader(
            self::stream(
                self::archive(
                    data: '<part/>',
                    crc: 1,
                ),
            ),
        );

        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the checksum of "part.xml" does not match');

        $reader->contents('part.xml');
    }
}
