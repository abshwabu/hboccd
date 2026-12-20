<?php

namespace App\Modules\Migration\Console;

use App\Modules\Migration\Contracts\DataQualityGateContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunDataQualityGatesCommand extends Command
{
    protected $signature = 'migration:quality-gates {branch_code : Branch code (e.g. SHA or KOF)}';

    protected $description = 'Run master-data quality checks and opening-balance GL cross-checks for a branch.';

    public function handle(DataQualityGateContract $gates): int
    {
        $code = strtoupper((string) $this->argument('branch_code'));
        $branchId = DB::table('branches')->where('code', $code)->value('id');

        if (! is_numeric($branchId)) {
            $this->error("Branch [{$code}] not found.");

            return self::FAILURE;
        }

        $master = $gates->runMasterDataChecks((int) $branchId);
        $opening = $gates->runOpeningBalanceCrossChecks((int) $branchId);

        $this->info('Master data gate: '.($master['passed'] ? 'PASS' : 'FAIL').' ('.count($master['issues']).' issues)');
        $this->info('Opening balance cross-checks: '.($opening['passed'] ? 'PASS' : 'FAIL'));

        return ($master['passed'] && $opening['passed']) ? self::SUCCESS : self::FAILURE;
    }
}
