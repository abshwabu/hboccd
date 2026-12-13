<?php

namespace App\Modules\Migration\Services;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SpreadsheetReader
{
    /**
     * Read an .xlsx or .csv file into normalized associative rows.
     *
     * @return list<array{row_number: int, data: array<string, string|null>}>
     */
    public function read(string $filePath): array
    {
        if (! is_file($filePath)) {
            throw new InvalidArgumentException("Import file not found at [{$filePath}].");
        }

        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rawRows = $sheet->toArray(null, true, false, false);

        if ($rawRows === []) {
            return [];
        }

        $headerRow = array_shift($rawRows);
        $headers = array_map(
            static fn (mixed $header): string => strtolower(trim((string) $header)),
            $headerRow,
        );

        $rows = [];
        foreach ($rawRows as $index => $values) {
            $assoc = [];
            $hasAnyValue = false;

            foreach ($headers as $colIndex => $header) {
                if ($header === '') {
                    continue;
                }

                $val = $values[$colIndex] ?? null;
                $stringVal = $val === null ? null : trim((string) $val);
                if ($stringVal === '') {
                    $stringVal = null;
                }

                if ($stringVal !== null) {
                    $hasAnyValue = true;
                }

                $assoc[$header] = $stringVal;
            }

            if (! $hasAnyValue) {
                continue;
            }

            $rows[] = [
                'row_number' => $index + 2, // 1-based Excel row (row 1 = header)
                'data' => $assoc,
            ];
        }

        return $rows;
    }
}
