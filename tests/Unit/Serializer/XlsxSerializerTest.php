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

namespace Unit\Serializer;

use Fixture\Serializer\Address;
use Fixture\Serializer\Appointment;
use Fixture\Serializer\Contact;
use Fixture\Serializer\Delivery;
use Fixture\Serializer\EmptyObject;
use Fixture\Serializer\Invoice;
use Fixture\Serializer\Parcel;
use Fixture\Serializer\Status;
use PHPUnit\Framework\TestCase;
use Tuxxedo\Container\Container;
use Tuxxedo\Serializer\Converter\TemporalConverter;
use Tuxxedo\Serializer\SerializerException;
use Tuxxedo\Serializer\SerializerInputException;
use Tuxxedo\Serializer\SerializerManager;
use Tuxxedo\Serializer\TabularColumn;
use Tuxxedo\Serializer\Xlsx\ZipReader;
use Tuxxedo\Serializer\Xlsx\ZipWriter;
use Tuxxedo\Serializer\XlsxErrorCells;
use Tuxxedo\Serializer\XlsxSerializer;
use Tuxxedo\Temporal\Instant;
use Tuxxedo\Temporal\LocalDate;
use Tuxxedo\Temporal\LocalDateTime;
use Tuxxedo\Temporal\LocalTime;
use Tuxxedo\Temporal\TimeZone;
use Tuxxedo\Validator\Validator;
use Tuxxedo\Validator\ViolationInterface;

class XlsxSerializerTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixture/Serializer/Xlsx';

    private function serializer(
        string $sheetName = 'Sheet1',
        bool $skipEmptyCells = false,
        XlsxErrorCells $errorCells = XlsxErrorCells::THROW,
        bool $boldHeader = true,
        bool $freezeHeader = true,
    ): XlsxSerializer {
        return new XlsxSerializer(
            validator: new Validator(new Container()),
            sheetName: $sheetName,
            skipEmptyCells: $skipEmptyCells,
            errorCells: $errorCells,
            boldHeader: $boldHeader,
            freezeHeader: $freezeHeader,
        );
    }

    private static function fixture(
        string $name,
    ): string {
        return (string) \file_get_contents(self::FIXTURES . '/' . $name);
    }

    private static function part(
        string $xlsx,
        string $name,
    ): string {
        $stream = \fopen('php://memory', 'r+');

        self::assertIsResource($stream);

        \fwrite($stream, $xlsx);

        return (new ZipReader($stream))->contents($name);
    }

    private static function text(
        string $reference,
        string $value,
    ): string {
        return '<c r="' . $reference . '" t="inlineStr"><is><t xml:space="preserve">' . $value . '</t></is></c>';
    }

    private static function delivery(): Delivery
    {
        return new Delivery(
            id: 1,
            label: 'Box',
            weight: 2.5,
            signed: true,
            status: Status::BLOCKED,
            day: LocalDate::of(
                year: 2026,
                month: 12,
                day: 22,
            ),
            window: LocalTime::of(
                hour: 12,
            ),
            at: Instant::parse('2026-12-22T12:00:00Z'),
            address: new Address('Main 1', 'Prague'),
        );
    }

    public function testEncodeWritesTypedCells(): void
    {
        $header = '';
        $columns = [
            'id',
            'label',
            'weight',
            'signed',
            'status',
            'day',
            'window',
            'at',
            'address.street',
            'address.city',
            'note',
        ];

        foreach ($columns as $index => $column) {
            $header .= self::text(\chr(65 + $index) . '1', $column);
        }

        self::assertSame(
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . '<row r="1">' . $header . '</row>'
            . '<row r="2">'
            . '<c r="A2"><v>1</v></c>'
            . self::text('B2', 'Box')
            . '<c r="C2"><v>2.5</v></c>'
            . '<c r="D2" t="b"><v>1</v></c>'
            . self::text('E2', 'blocked')
            . '<c r="F2" s="1"><v>46378</v></c>'
            . '<c r="G2" s="2"><v>0.5</v></c>'
            . '<c r="H2" s="3"><v>46378.5</v></c>'
            . self::text('I2', 'Main 1')
            . self::text('J2', 'Prague')
            . '</row>'
            . '</sheetData></worksheet>',
            self::part(
                xlsx: $this->serializer(
                    boldHeader: false,
                    freezeHeader: false,
                )->encode(
                    [
                        self::delivery(),
                    ],
                ),
                name: 'xl/worksheets/sheet1.xml',
            ),
        );
    }

    public function testEncodeBoldsAndFreezesTheHeaderRowByDefault(): void
    {
        $xlsx = $this->serializer()->encode(
            values: [
                new Invoice(
                    id: 1,
                    total: '9.95',
                ),
            ],
        );

        self::assertStringContainsString(
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetData><row r="1">'
            . '<c r="A1" s="4" t="inlineStr"><is><t xml:space="preserve">id</t></is></c>'
            . '<c r="B1" s="4" t="inlineStr"><is><t xml:space="preserve">total</t></is></c>'
            . '</row>',
            self::part(
                xlsx: $xlsx,
                name: 'xl/worksheets/sheet1.xml',
            ),
        );

        self::assertStringContainsString(
            '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>',
            self::part(
                xlsx: $xlsx,
                name: 'xl/styles.xml',
            ),
        );
    }

    public function testEncodeWritesXlsxNumberStringsAsNumberCellsAndReadsThemBack(): void
    {
        $serializer = $this->serializer();
        $invoices = [
            new Invoice(
                id: 1,
                total: '-1234.50',
            ),
            new Invoice(
                id: 2,
                total: '12345678901234567890.123456789',
            ),
        ];

        $xlsx = $serializer->encode($invoices);

        self::assertStringContainsString(
            '<c r="B2"><v>-1234.50</v></c>',
            self::part(
                xlsx: $xlsx,
                name: 'xl/worksheets/sheet1.xml',
            ),
        );

        self::assertEquals(
            $invoices,
            $serializer->decode(
                xlsx: $xlsx,
                className: Invoice::class,
            ),
        );
    }

    public function testEncodeRejectsXlsxNumberStringsThatAreNotDecimals(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Unable to write "1e5" as an XLSX number cell: expected a decimal number');

        $this->serializer()->encode(
            values: [
                new Invoice(
                    id: 1,
                    total: '1e5',
                ),
            ],
        );
    }

    public function testDecodeLeavesOutPhoneticRuns(): void
    {
        $sheet = '<row r="1">'
            . self::text('A1', 'id')
            . self::text('B1', 'label')
            . self::text('C1', 'note')
            . '</row>'
            . '<row r="2">'
            . '<c r="A2"><v>1</v></c>'
            . '<c r="B2" t="s"><v>0</v></c>'
            . '<c r="C2" t="inlineStr"><is><r><t>東</t></r><rPh sb="0" eb="1"><t>トウ</t></rPh><r><t>京</t></r></is></c>'
            . '</row>'
            . '<row r="3">'
            . '<c r="A3"><v>2</v></c>'
            . '<c r="B3" t="s"><v>1</v></c>'
            . '</row>';

        $sharedStrings = '<si><r><t>東</t></r><r><t>京</t></r><rPh sb="0" eb="1"><t>トウ</t></rPh><rPh sb="1" eb="2"><t>キョウ</t></rPh><phoneticPr fontId="1"/></si>'
            . '<si><r><t>pla</t></r><r><t>in</t></r></si>';

        self::assertEquals(
            [
                new Parcel(
                    id: 1,
                    label: '東京',
                    note: '東京',
                ),
                new Parcel(
                    id: 2,
                    label: 'plain',
                ),
            ],
            $this->serializer()->decode(
                xlsx: self::workbook(
                    sheet: $sheet,
                    sharedStrings: $sharedStrings,
                ),
                className: Parcel::class,
            ),
        );
    }

    public function testEncodeWritesTheSheetName(): void
    {
        self::assertStringContainsString(
            '<sheet name="Q4 &amp; more" sheetId="1" r:id="rId1"/>',
            self::part(
                xlsx: $this->serializer(
                    sheetName: 'Q4 & more',
                )->encode([]),
                name: 'xl/workbook.xml',
            ),
        );
    }

    public function testEncodeEscapesTextAndControlCharacters(): void
    {
        self::assertStringContainsString(
            self::text('B2', 'A_x005F_x0041__x0001_&lt;&amp;&gt;'),
            self::part(
                xlsx: $this->serializer()->encode(
                    [
                        new Parcel(
                            id: 1,
                            label: "A_x0041_\x01<&>",
                        ),
                    ],
                ),
                name: 'xl/worksheets/sheet1.xml',
            ),
        );
    }

    public function testEncodeWritesDatesBefore1900AsText(): void
    {
        self::assertStringContainsString(
            self::text('C2', '1899-12-31'),
            self::part(
                xlsx: $this->serializer()->encode(
                    [
                        new Parcel(
                            id: 1,
                            label: 'Old',
                            shippedOn: LocalDate::of(
                                year: 1899,
                                month: 12,
                                day: 31,
                            ),
                        ),
                    ],
                ),
                name: 'xl/worksheets/sheet1.xml',
            ),
        );
    }

    public function testEncodeStreamYieldsTheSameWorkbookAsEncode(): void
    {
        $serializer = $this->serializer();
        $chunks = \iterator_to_array(
            iterator: $serializer->encodeStream(
                [
                    self::delivery(),
                ],
            ),
            preserve_keys: false,
        );

        self::assertGreaterThan(1, \sizeof($chunks));
        self::assertSame(
            $serializer->encode(
                [
                    self::delivery(),
                ],
            ),
            \implode('', $chunks),
        );
    }

    public function testEncodeRejectsMixedClasses(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('every value must be of the same class');

        $this->serializer()->encode(
            [
                new Parcel(
                    id: 1,
                    label: 'Box',
                ),
                new Address('Main 1', 'Prague'),
            ],
        );
    }

    public function testEncodeRejectsNonFiniteNumbers(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('a finite number');

        $this->serializer()->encode(
            [
                new Parcel(
                    id: 1,
                    label: 'Box',
                    weight: \INF,
                ),
            ],
        );
    }

    public function testRoundTrip(): void
    {
        $deliveries = [
            self::delivery(),
            new Delivery(
                id: 2,
                label: "Crate_x0041_\x01<&>",
                weight: 0.25,
                signed: false,
                status: Status::ACTIVE,
                day: LocalDate::of(
                    year: 1899,
                    month: 12,
                    day: 31,
                ),
                window: LocalTime::of(
                    hour: 18,
                    minute: 30,
                ),
                at: Instant::parse('1999-01-02T03:04:05Z'),
                note: 'fragile',
            ),
        ];

        $serializer = $this->serializer();

        self::assertEquals($deliveries, $serializer->decode($serializer->encode($deliveries), Delivery::class));
    }

    public function testLocalDateTimeAndInstantRoundTripInTheConfiguredTimeZone(): void
    {
        $appointments = [
            new Appointment(
                label: 'Dentist',
                startsAt: LocalDateTime::of(
                    year: 2026,
                    month: 10,
                    day: 25,
                    hour: 2,
                    minute: 30,
                ),
                bookedAt: Instant::parse('2026-07-16T10:00:00Z'),
            ),
        ];

        $copenhagen = new XlsxSerializer(
            validator: new Validator(new Container()),
            temporalConverter: new TemporalConverter(
                timeZone: TimeZone::parse('Europe/Copenhagen'),
            ),
        );

        $xlsx = $copenhagen->encode($appointments);

        self::assertEquals($appointments, $copenhagen->decode($xlsx, Appointment::class));

        $readAsUtc = $this->serializer()->decode($xlsx, Appointment::class);

        self::assertCount(1, $readAsUtc);
        self::assertInstanceOf(Appointment::class, $readAsUtc[0]);
        self::assertTrue($readAsUtc[0]->startsAt->equals($appointments[0]->startsAt));
        self::assertTrue($readAsUtc[0]->bookedAt->equals(Instant::parse('2026-07-16T12:00:00Z')));
    }

    public function testEmptyWorkbookRoundTripsToNothing(): void
    {
        $serializer = $this->serializer();

        self::assertSame([], $serializer->decode($serializer->encode([]), Contact::class));
    }

    public function testDecodeReadsTheFirstSheetByDefault(): void
    {
        self::assertSame([], $this->serializer()->decode(self::fixture('workbook.xlsx'), Parcel::class));
    }

    public function testDecodeReadsANamedSheetInsideARange(): void
    {
        self::assertEquals(
            [
                new Parcel(
                    id: 1,
                    label: 'Box',
                    shippedOn: LocalDate::of(
                        year: 2026,
                        month: 12,
                        day: 22,
                    ),
                    note: 'fragile',
                    weight: 2.5,
                    fragile: true,
                ),
                new Parcel(
                    id: 2,
                    label: 'Crate!',
                    shippedOn: LocalDate::of(
                        year: 2026,
                        month: 12,
                        day: 23,
                    ),
                    weight: 10.0,
                    fragile: false,
                ),
                new Parcel(
                    id: 3,
                    label: 'Pallet',
                    shippedOn: LocalDate::of(
                        year: 2026,
                        month: 12,
                        day: 24,
                    ),
                ),
            ],
            $this->serializer(
                errorCells: XlsxErrorCells::EMPTY,
            )->decode(
                xlsx: self::fixture('workbook.xlsx'),
                className: Parcel::class,
                sheet: 'Shipments',
                range: 'E5:J9',
            ),
        );
    }

    public function testDecodeReadsASheetByIndex(): void
    {
        $parcels = $this->serializer(
            skipEmptyCells: true,
            errorCells: XlsxErrorCells::EMPTY,
        )->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            sheet: 1,
            range: 'A3:Z100',
        );

        self::assertCount(4, $parcels);
        self::assertSame('Beyond', $parcels[3]->label);
    }

    public function testDecodeSkippingEmptyCellsSkipsRowsEmptyInsideTheRange(): void
    {
        self::assertCount(
            3,
            $this->serializer(
                skipEmptyCells: true,
                errorCells: XlsxErrorCells::EMPTY,
            )->decode(
                xlsx: self::fixture('workbook.xlsx'),
                className: EmptyObject::class,
                sheet: 'Shipments',
                range: 'F2:J9',
            ),
        );
    }

    public function testDecodeClipsColumnsToTheRange(): void
    {
        self::assertEquals(
            [
                new Parcel(
                    id: 1,
                    label: 'Box',
                ),
            ],
            $this->serializer()->decode(
                xlsx: self::fixture('workbook.xlsx'),
                className: Parcel::class,
                sheet: 'Shipments',
                range: 'E5:F6',
            ),
        );
    }

    public function testDecodeWithoutSkippingEmptyCellsNeedsTheHeaderInTheFirstRow(): void
    {
        self::assertSame(
            [],
            $this->serializer(
                errorCells: XlsxErrorCells::EMPTY,
            )->decode(
                xlsx: self::fixture('workbook.xlsx'),
                className: Parcel::class,
                sheet: 'Shipments',
            ),
        );
    }

    public function testDecodeSkippingEmptyCellsFindsPaddedData(): void
    {
        self::assertEquals(
            [
                new Parcel(
                    id: 7,
                    label: 'Bag',
                ),
            ],
            $this->serializer(
                skipEmptyCells: true,
            )->decode(
                xlsx: self::fixture('workbook.xlsx'),
                className: Parcel::class,
                sheet: 'Padded',
            ),
        );
    }

    public function testDecodeThrowsOnErrorCellsByDefault(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('The XLSX cell H7 holds the error #N/A');

        $this->serializer()->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            sheet: 'Shipments',
            range: 'E5:J9',
        );
    }

    public function testDecodeHonoursTheDate1904SystemAndCellsWithoutReferences(): void
    {
        self::assertEquals(
            [
                new Parcel(
                    id: 9,
                    label: 'Tube',
                    shippedOn: LocalDate::of(
                        year: 2026,
                        month: 12,
                        day: 22,
                    ),
                ),
            ],
            $this->serializer()->decode(self::fixture('date1904.xlsx'), Parcel::class),
        );
    }

    public function testDecodeStreamHydratesRowByRow(): void
    {
        $stream = \fopen(self::FIXTURES . '/workbook.xlsx', 'rb');

        self::assertIsResource($stream);

        $parcels = \iterator_to_array(
            $this->serializer(
                skipEmptyCells: true,
            )->decodeStream(
                stream: $stream,
                className: Parcel::class,
                sheet: 'Padded',
            ),
        );

        \fclose($stream);

        self::assertEquals(
            [
                0 => new Parcel(
                    id: 7,
                    label: 'Bag',
                ),
            ],
            $parcels,
        );
    }

    public function testDecodeRejectsUnknownSheetNames(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('The XLSX workbook has no sheet named "Missing"');

        $this->serializer()->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            sheet: 'Missing',
        );
    }

    public function testDecodeRejectsUnknownSheetIndexes(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('The XLSX workbook has no sheet at index 5');

        $this->serializer()->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            sheet: 5,
        );
    }

    public function testDecodeRejectsMissingSharedStrings(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('cell A1 refers to a shared string that does not exist');

        $this->serializer()->decode(self::fixture('shared-string.xlsx'), Parcel::class);
    }

    public function testDecodeRejectsDoctypes(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('XML input must not contain a DOCTYPE');

        $this->serializer()->decode(self::fixture('doctype.xlsx'), Parcel::class);
    }

    public function testDecodeRejectsMalformedSheets(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('Malformed XML input');

        $this->serializer()->decode(self::fixture('malformed.xlsx'), Parcel::class);
    }

    public function testDecodeRejectsWorkbooksWithoutRelationships(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the part "xl/workbook.xml" is missing');

        $this->serializer()->decode(self::fixture('no-relationships.xlsx'), Parcel::class);
    }

    public function testDecodeRejectsSheetsWithoutAPart(): void
    {
        self::expectException(SerializerInputException::class);
        self::expectExceptionMessage('the part "Orphan" is missing');

        $this->serializer()->decode(self::fixture('missing-sheet.xlsx'), Parcel::class);
    }

    public function testSheetNamesAreValidated(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Invalid XLSX sheet name "a/b"');

        $this->serializer(
            sheetName: 'a/b',
        );
    }

    public function testSheetNamesMustNotStartWithAnApostrophe(): void
    {
        self::expectException(SerializerException::class);

        $this->serializer(
            sheetName: "'quoted",
        );
    }

    public function testSheetIndexesMustNotBeNegative(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Invalid XLSX sheet index -1');

        $this->serializer()->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            sheet: -1,
        );
    }

    public function testRangesMustBeWellFormed(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Invalid XLSX cell range "B2"');

        $this->serializer()->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            range: 'B2',
        );
    }

    public function testRangesMustStartBeforeTheyEnd(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Invalid XLSX cell range "F2:B100"');

        $this->serializer()->decode(
            xlsx: self::fixture('workbook.xlsx'),
            className: Parcel::class,
            range: 'F2:B100',
        );
    }

    public function testEncodeWritesTheChosenColumnsInOrderWithTheirHeaders(): void
    {
        $serializer = $this->serializer();

        self::assertSame(
            [
                1 => [
                    'Number',
                    'Name',
                    'Note',
                ],
                2 => [
                    '1',
                    'Box',
                    'fragile',
                ],
                3 => [
                    '2',
                    'Bag',
                ],
            ],
            \iterator_to_array(
                $serializer->readStream(
                    self::stream(
                        $serializer->encode(
                            values: self::parcels(),
                            columns: self::parcelColumns(),
                        ),
                    ),
                ),
            ),
        );
    }

    public function testReadStreamStartsEachRowAtTheFirstColumnOfTheRange(): void
    {
        $serializer = $this->serializer();

        self::assertSame(
            [
                1 => [
                    'Name',
                    'Note',
                ],
                2 => [
                    'Box',
                    'fragile',
                ],
                3 => [
                    'Bag',
                ],
            ],
            \iterator_to_array(
                $serializer->readStream(
                    stream: self::stream(
                        $serializer->encode(
                            values: self::parcels(),
                            columns: self::parcelColumns(),
                        ),
                    ),
                    range: 'B1:C10',
                ),
            ),
        );
    }

    public function testEncodeRejectsColumnsThatAreNotColumnsOfTheClass(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Column "nickname" is not a column of the class');

        $this->serializer()->encode(
            values: self::parcels(),
            columns: [
                new TabularColumn(
                    key: 'nickname',
                    header: 'Nickname',
                ),
            ],
        );
    }

    public function testDecodeReadsBackAnEncodeWithColumns(): void
    {
        $serializer = $this->serializer();

        self::assertEquals(
            self::parcels(),
            $serializer->decode(
                xlsx: $serializer->encode(
                    values: self::parcels(),
                    columns: self::parcelColumns(),
                ),
                className: Parcel::class,
                columns: self::parcelColumns(),
            ),
        );
    }

    public function testDecodeRejectsColumnsThatAreNotColumnsOfTheClass(): void
    {
        self::expectException(SerializerException::class);
        self::expectExceptionMessage('Column "nickname" is not a column of the class');

        $serializer = $this->serializer();

        $serializer->decode(
            xlsx: $serializer->encode(
                values: self::parcels(),
            ),
            className: Parcel::class,
            columns: [
                new TabularColumn(
                    key: 'nickname',
                    header: 'Nickname',
                ),
            ],
        );
    }

    public function testDecodeResultsMapHeadersAndCarryOnPastInvalidRows(): void
    {
        $serializer = $this->serializer();

        $xlsx = $serializer->encode(
            values: [
                new Parcel(
                    id: 1,
                    label: '7',
                ),
                new Parcel(
                    id: 2,
                    label: 'x',
                ),
                new Parcel(
                    id: 3,
                    label: '9',
                ),
            ],
            columns: [
                new TabularColumn(
                    key: 'id',
                    header: 'Row',
                ),
                new TabularColumn(
                    key: 'label',
                    header: 'Number',
                ),
            ],
        );

        $results = [];

        $rows = $serializer->decodeResults(
            stream: self::stream($xlsx),
            className: Contact::class,
            columns: self::contactColumns(),
        );

        foreach ($rows as $index => $result) {
            $results[$index] = [
                $result->rowNumber,
                $result->value,
                \array_map(
                    static fn (ViolationInterface $violation): string => $violation->propertyPath,
                    $result->violations,
                ),
            ];
        }

        self::assertEquals(
            [
                0 => [
                    2,
                    new Contact(
                        id: 7,
                        fullName: '1',
                    ),
                    [],
                ],
                1 => [
                    3,
                    null,
                    [
                        'id',
                    ],
                ],
                2 => [
                    4,
                    new Contact(
                        id: 9,
                        fullName: '3',
                    ),
                    [],
                ],
            ],
            $results,
        );
    }

    /**
     * @return list<Parcel>
     */
    private static function parcels(): array
    {
        return [
            new Parcel(
                id: 1,
                label: 'Box',
                note: 'fragile',
            ),
            new Parcel(
                id: 2,
                label: 'Bag',
            ),
        ];
    }

    /**
     * @return list<TabularColumn>
     */
    private static function parcelColumns(): array
    {
        return [
            new TabularColumn(
                key: 'id',
                header: 'Number',
            ),
            new TabularColumn(
                key: 'label',
                header: 'Name',
            ),
            new TabularColumn(
                key: 'note',
                header: 'Note',
            ),
        ];
    }

    /**
     * @return list<TabularColumn>
     */
    private static function contactColumns(): array
    {
        return [
            new TabularColumn(
                key: 'id',
                header: 'Number',
            ),
            new TabularColumn(
                key: 'full_name',
                header: 'Row',
            ),
        ];
    }

    private static function workbook(
        string $sheet,
        string $sharedStrings,
    ): string {
        $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $parts = [
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . $relationships . '/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="' . $namespace . '" xmlns:r="' . $relationships . '">'
                . '<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . $relationships . '/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="' . $relationships . '/sharedStrings" Target="sharedStrings.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="' . $namespace . '"><sheetData>' . $sheet . '</sheetData></worksheet>',
            'xl/sharedStrings.xml' => '<sst xmlns="' . $namespace . '">' . $sharedStrings . '</sst>',
        ];

        $zip = new ZipWriter();
        $bytes = '';

        foreach ($parts as $name => $xml) {
            $chunks = $zip->entry(
                name: $name,
                chunks: [
                    $xml,
                ],
            );

            foreach ($chunks as $chunk) {
                $bytes .= $chunk;
            }
        }

        foreach ($zip->finish() as $chunk) {
            $bytes .= $chunk;
        }

        return $bytes;
    }

    /**
     * @return resource
     */
    private static function stream(
        string $xlsx,
    ): mixed {
        $stream = \fopen('php://memory', 'r+');

        self::assertIsResource($stream);

        \fwrite($stream, $xlsx);

        return $stream;
    }

    public function testManagerPassesOptionsThrough(): void
    {
        $xlsx = new SerializerManager(new Validator(new Container()))->xlsx(
            sheetName: 'Report',
            skipEmptyCells: true,
            errorCells: XlsxErrorCells::EMPTY,
            boldHeader: false,
            freezeHeader: false,
        );

        self::assertInstanceOf(XlsxSerializer::class, $xlsx);
        self::assertSame('Report', $xlsx->sheetName);
        self::assertTrue($xlsx->skipEmptyCells);
        self::assertSame(XlsxErrorCells::EMPTY, $xlsx->errorCells);
        self::assertFalse($xlsx->boldHeader);
        self::assertFalse($xlsx->freezeHeader);
    }
}
