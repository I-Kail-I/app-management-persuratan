<?php

namespace App\Libraries;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetReader
{
    public static function rows(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'csv' => self::csvRows($path),
            'xlsx' => self::xlsxRows($path),
            default => throw new RuntimeException('Gunakan berkas CSV atau XLSX.'),
        };
    }

    private static function csvRows(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Berkas CSV tidak dapat dibaca.');
        }
        $first = fgets($handle);
        if ($first === false) {
            fclose($handle);
            return [];
        }
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            $rows[] = array_map(static fn ($value): string => trim((string) $value), $row);
        }
        fclose($handle);
        return $rows;
    }

    private static function xlsxRows(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Berkas XLSX tidak dapat dibaca.');
        }
        try {
            if ($zip->numFiles > 1000) {
                throw new RuntimeException('Berkas XLSX berisi terlalu banyak komponen.');
            }
            $uncompressedBytes = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $uncompressedBytes += (int) ($zip->statIndex($index)['size'] ?? 0);
                if ($uncompressedBytes > 20 * 1024 * 1024) {
                    throw new RuntimeException('Ukuran hasil ekstraksi XLSX maksimal 20 MB.');
                }
            }
            $workbook = self::xml($zip->getFromName('xl/workbook.xml'));
            $relations = self::xml($zip->getFromName('xl/_rels/workbook.xml.rels'));
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            $shared = [];
            if ($sharedXml !== false) {
                foreach (self::xml($sharedXml)->si as $item) {
                    $shared[] = self::text($item);
                }
            }
            $relationMap = [];
            foreach ($relations->Relationship as $relation) {
                $relationMap[(string) $relation['Id']] = (string) $relation['Target'];
            }
            $sheet = $workbook->sheets->sheet[0] ?? null;
            if ($sheet === null) {
                return [];
            }
            $namespace = $workbook->getNamespaces(true);
            $relationship = $sheet->attributes($namespace['r'] ?? '')->id;
            $target = $relationMap[(string) $relationship] ?? '';
            $sheetPath = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . ltrim($target, '/');
            $sheetXml = self::xml($zip->getFromName($sheetPath));
            $rows = [];
            foreach ($sheetXml->sheetData->row ?? [] as $row) {
                $cells = [];
                foreach ($row->c as $cell) {
                    $reference = (string) $cell['r'];
                    preg_match('/^[A-Z]+/', $reference, $matches);
                    $column = self::columnIndex($matches[0] ?? 'A');
                    $value = (string) ($cell->v ?? '');
                    if ((string) $cell['t'] === 's') {
                        $value = $shared[(int) $value] ?? '';
                    } elseif ((string) $cell['t'] === 'inlineStr') {
                        $value = self::text($cell->is ?? new SimpleXMLElement('<is/>'));
                    }
                    $cells[$column] = trim($value);
                }
                if ($cells !== []) {
                    $rows[] = array_values(array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells));
                }
            }
            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function xml(string|false $xml): SimpleXMLElement
    {
        if ($xml === false) {
            throw new RuntimeException('Struktur berkas XLSX tidak lengkap.');
        }
        $parsed = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($parsed === false) {
            throw new RuntimeException('Struktur berkas spreadsheet tidak valid.');
        }
        return $parsed;
    }

    private static function text(SimpleXMLElement $element): string
    {
        $parts = [];
        foreach ($element->xpath('.//*[local-name()="t"]') ?: [] as $text) {
            $parts[] = (string) $text;
        }
        return implode('', $parts);
    }

    private static function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }
        return $index - 1;
    }
}
