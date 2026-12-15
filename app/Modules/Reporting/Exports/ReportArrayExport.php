<?php

namespace App\Modules\Reporting\Exports;

use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportResult;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class ReportArrayExport implements FromArray, WithHeadings, WithTitle
{
    public function __construct(
        private readonly ReportResult $result,
    ) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(
            static fn (ReportColumn $col): string => $col->label,
            $this->result->columns,
        );
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $rows = [];
        foreach ($this->result->rows as $row) {
            $line = [];
            foreach ($this->result->columns as $col) {
                $line[] = $row[$col->key] ?? '';
            }
            $rows[] = $line;
        }

        if ($this->result->summary !== []) {
            $totalLine = [];
            foreach ($this->result->columns as $idx => $col) {
                if (array_key_exists($col->key, $this->result->summary)) {
                    $totalLine[] = $this->result->summary[$col->key];
                } elseif ($idx === 0) {
                    $totalLine[] = 'TOTAL';
                } else {
                    $totalLine[] = '';
                }
            }
            $rows[] = $totalLine;
        }

        return $rows;
    }

    public function title(): string
    {
        return substr(preg_replace('/[^A-Za-z0-9 _-]/', '', $this->result->title) ?? 'Report', 0, 31);
    }
}
