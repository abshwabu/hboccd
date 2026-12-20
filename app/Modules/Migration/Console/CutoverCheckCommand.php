<?php

namespace App\Modules\Migration\Console;

use App\Modules\Migration\Contracts\DataQualityGateContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CutoverCheckCommand extends Command
{
    protected $signature = 'erp:cutover:check {branch : Branch code (e.g. SHA or KOF)}';

    protected $description = 'Run all go-live cut-over gates for a branch and print pass/fail with links.';

    public function handle(DataQualityGateContract $gates): int
    {
        $code = strtoupper((string) $this->argument('branch'));
        $branchId = DB::table('branches')->where('code', $code)->value('id');

        if (! is_numeric($branchId)) {
            $this->error("Branch [{$code}] not found.");

            return self::FAILURE;
        }

        $master = $gates->runMasterDataChecks((int) $branchId);
        $opening = $gates->runOpeningBalanceCrossChecks((int) $branchId);

        $this->line("Cut-over Gate Check for Branch [{$code}]");
        $this->line('  Master Data Gate: '.($master['passed'] ? 'PASS' : 'FAIL').' -> '.url('/admin/imports'));
        $this->line('  Opening Balance Cross-Checks: '.($opening['passed'] ? 'PASS' : 'FAIL').' -> '.url('/admin/reports'));

        return ($master['passed'] && $opening['passed']) ? self::SUCCESS : self::FAILURE;
    }
}
