<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

/**
 * Detects missing document numbers across branch-scoped document sequences.
 */
class DocumentGapDetector
{
    /**
     * Optional per-type source table overrides registered by domain modules.
     *
     * @var array<string, array{table: string, number_column: string, branch_column: string}>
     */
    private array $sources = [];

    public function registerSource(
        string $type,
        string $table,
        string $numberColumn = 'document_no',
        string $branchColumn = 'branch_id',
    ): void {
        $this->sources[$type] = [
            'table' => $table,
            'number_column' => $numberColumn,
            'branch_column' => $branchColumn,
        ];
    }

    /**
     * @return list<array{
     *     branch_id: int,
     *     branch_code: string,
     *     type: string,
     *     prefix: string,
     *     expected_max: int,
     *     missing_numbers: list<string>,
     *     missing_count: int,
     * }>
     */
    public function detect(?string $type = null, ?int $branchId = null): array
    {
        $query = DocumentSequence::query()
            ->with('branch')
            ->orderBy('branch_id')
            ->orderBy('type');

        if ($type !== null) {
            $query->where('type', $type);
        }

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $report = [];

        foreach ($query->get() as $sequence) {
            $branchCode = $sequence->branch->code ?? 'UNK';
            $expectedMax = max(0, $sequence->next_number - 1);
            $presentNumbers = $this->loadPresentSequenceNumbers($sequence, $branchCode);

            $missing = [];
            for ($n = 1; $n <= $expectedMax; $n++) {
                if (! isset($presentNumbers[$n])) {
                    $missing[] = $sequence->formatNumber($branchCode, $n);
                }
            }

            $report[] = [
                'branch_id' => $sequence->branch_id,
                'branch_code' => $branchCode,
                'type' => $sequence->type,
                'prefix' => $sequence->prefix,
                'expected_max' => $expectedMax,
                'missing_numbers' => $missing,
                'missing_count' => count($missing),
            ];
        }

        return $report;
    }

    /**
     * @return array<int, true>
     */
    private function loadPresentSequenceNumbers(DocumentSequence $sequence, string $branchCode): array
    {
        if (array_key_exists($sequence->type, $this->sources)) {
            $source = $this->sources[$sequence->type];
            $prefixPattern = "{$branchCode}-{$sequence->prefix}-";

            $values = DB::table($source['table'])
                ->where($source['branch_column'], $sequence->branch_id)
                ->pluck($source['number_column']);

            $present = [];
            foreach ($values as $value) {
                if (! is_string($value) || ! str_starts_with($value, $prefixPattern)) {
                    continue;
                }

                $numericPart = substr($value, strlen($prefixPattern));
                if (ctype_digit($numericPart)) {
                    $present[(int) $numericPart] = true;
                }
            }

            return $present;
        }

        $numbers = DB::table('document_numbers')
            ->where('branch_id', $sequence->branch_id)
            ->where('type', $sequence->type)
            ->pluck('sequence_number');

        $present = [];
        foreach ($numbers as $number) {
            if (is_numeric($number)) {
                $present[(int) $number] = true;
            }
        }

        return $present;
    }
}
