<?php

namespace App\Modules\Core\Console\Commands;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\DocumentGapDetector;
use Illuminate\Console\Command;

class DetectDocumentGapsCommand extends Command
{
    protected $signature = 'core:document-gaps
        {--branch= : Filter by branch code (e.g. SHA) or branch ID}
        {--type= : Filter by document type (e.g. purchase_order)}';

    protected $description = 'Detect and report missing document sequence numbers per branch and type';

    public function handle(DocumentGapDetector $detector): int
    {
        $branchOption = $this->option('branch');
        $typeOption = $this->option('type');

        $branchId = null;
        if (is_string($branchOption) && $branchOption !== '') {
            $branchId = ctype_digit($branchOption)
                ? (int) $branchOption
                : Branch::query()->where('code', strtoupper($branchOption))->value('id');

            if ($branchId === null) {
                $this->components->error("Branch [{$branchOption}] not found.");

                return self::FAILURE;
            }
        }

        $type = is_string($typeOption) && $typeOption !== '' ? $typeOption : null;
        $rows = $detector->detect($type, $branchId);

        $tableRows = [];
        $totalGaps = 0;

        foreach ($rows as $row) {
            $totalGaps += $row['missing_count'];
            $tableRows[] = [
                $row['branch_code'],
                $row['type'],
                $row['prefix'],
                (string) $row['expected_max'],
                (string) $row['missing_count'],
                $row['missing_count'] > 0 ? implode(', ', $row['missing_numbers']) : 'None',
            ];
        }

        $this->table(
            ['Branch', 'Type', 'Prefix', 'Issued Max', 'Gaps', 'Missing Numbers'],
            $tableRows,
        );

        if ($totalGaps === 0) {
            $this->components->info('No document number gaps detected.');
        } else {
            $this->components->warn("Detected {$totalGaps} missing document number(s).");
        }

        return self::SUCCESS;
    }
}
