<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Support\DataTransfer;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads uploaded CSV and Excel (.xlsx) files into associative rows keyed by
 * normalized snake_case header names.
 */
class SpreadsheetReader
{
    /**
     * @return list<array<string, string>>
     */
    public function read(string $path, string $extension): array
    {
        $ext = strtolower($extension);

        $rawRows = match ($ext) {
            'csv', 'txt' => $this->readCsv($path),
            'xlsx' => $this->readXlsx($path),
            default => throw new RuntimeException('Unsupported file format. Upload a .xlsx or .csv file.'),
        };

        if ($rawRows === []) {
            return [];
        }

        $headerRow = array_shift($rawRows);
        $headers = array_map(
            static fn ($h): string => strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '_', (string) $h) ?? '', '_')),
            $headerRow,
        );

        $records = [];
        foreach ($rawRows as $row) {
            $assoc = [];
            $hasData = false;
            foreach ($headers as $idx => $key) {
                if ($key === '') {
                    continue;
                }
                $val = trim((string) ($row[$idx] ?? ''));
                if ($val !== '') {
                    $hasData = true;
                }
                $assoc[$key] = $val;
            }
            if ($hasData) {
                $records[] = $assoc;
            }
        }

        return $records;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Unable to open uploaded CSV file.');
        }

        $rows = [];
        $first = true;
        while (($data = fgetcsv($handle)) !== false) {
            if ($first && isset($data[0])) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
                $first = false;
            }
            $rows[] = array_map(static fn ($v): string => (string) ($v ?? ''), $data);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open uploaded Excel (.xlsx) file.');
        }

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($ssXml) && $ssXml !== '') {
            $ss = @simplexml_load_string($ssXml);
            if ($ss instanceof SimpleXMLElement) {
                foreach ($ss->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (! is_string($sheetXml) || $sheetXml === '') {
            throw new RuntimeException('Excel file does not contain a readable worksheet.');
        }

        $xml = @simplexml_load_string($sheetXml);
        if (! $xml instanceof SimpleXMLElement || ! isset($xml->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowVals = [];
            $maxCol = -1;
            $fallbackIdx = 0;

            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIdx = $ref !== '' ? $this->colIndexFromRef($ref) : $fallbackIdx;
                $fallbackIdx = $colIdx + 1;
                if ($colIdx > $maxCol) {
                    $maxCol = $colIdx;
                }

                $type = (string) ($cell['t'] ?? '');
                $value = match ($type) {
                    's' => $sharedStrings[(int) ($cell->v ?? 0)] ?? '',
                    'inlineStr' => (string) ($cell->is->t ?? ''),
                    'b' => ((string) ($cell->v ?? '0')) === '1' ? '1' : '0',
                    default => (string) ($cell->v ?? ''),
                };

                $rowVals[$colIdx] = $value;
            }

            if ($maxCol >= 0) {
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[] = $rowVals[$i] ?? '';
                }
                $rows[] = $dense;
            }
        }

        return $rows;
    }

    private function colIndexFromRef(string $ref): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }
}
