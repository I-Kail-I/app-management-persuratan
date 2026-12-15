<?php

use App\Libraries\SpreadsheetReader;
use CodeIgniter\Test\CIUnitTestCase;

final class SpreadsheetReaderTest extends CIUnitTestCase
{
    public function testReadsSemicolonSeparatedCsvAndQuotedValues(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'letters-');
        file_put_contents($path, "Nomor surat;Perihal\r\nS-001;\"Rapat; koordinasi\"\r\n");

        try {
            $this->assertSame([
                ['Nomor surat', 'Perihal'],
                ['S-001', 'Rapat; koordinasi'],
            ], SpreadsheetReader::rows($path, 'csv'));
        } finally {
            unlink($path);
        }
    }

    public function testReadsFirstSheetFromXlsxWithSharedAndInlineStringsAndSparseCells(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'letters-');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Nomor surat</t></si><si><t>S-001</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c></row><row r="2"><c r="A2" t="s"><v>1</v></c><c r="C2" t="inlineStr"><is><t>Rapat</t></is></c></row></sheetData></worksheet>');
        $zip->close();

        try {
            $this->assertSame([['Nomor surat'], ['S-001', '', 'Rapat']], SpreadsheetReader::rows($path, 'xlsx'));
        } finally {
            unlink($path);
        }
    }

    public function testReadsEmptyCsvAsNoRows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'letters-');

        try {
            $this->assertSame([], SpreadsheetReader::rows($path, 'csv'));
        } finally {
            unlink($path);
        }
    }

    public function testRejectsUnsupportedExtension(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gunakan berkas CSV atau XLSX.');

        SpreadsheetReader::rows('unused', 'ods');
    }

    public function testRejectsMissingCsvFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Berkas CSV tidak dapat dibaca.');

        SpreadsheetReader::rows(sys_get_temp_dir() . '/missing-spreadsheet.csv', 'csv');
    }

    public function testRejectsMalformedXlsxArchive(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'letters-');

        try {
            file_put_contents($path, 'not a zip archive');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Berkas XLSX tidak dapat dibaca.');

            SpreadsheetReader::rows($path, 'xlsx');
        } finally {
            unlink($path);
        }
    }
}
