<?php

namespace App\Modules\Credit\Console\Commands;

use App\Modules\Credit\Contracts\CreditControlServiceContract;
use Illuminate\Console\Command;

class CreditEvaluateCommand extends Command
{
    protected $signature = 'credit:evaluate {--branch= : Evaluate a specific branch ID}';

    protected $description = 'Evaluate customer credit terms and automatically set or clear credit_blocked_at';

    public function handle(CreditControlServiceContract $creditControl): int
    {
        $branchOpt = $this->option('branch');
        $branchId = is_numeric($branchOpt) ? (int) $branchOpt : null;

        $result = $creditControl->evaluateBranch($branchId);

        $this->info("Credit evaluation complete: {$result['blocked']} blocked, {$result['unblocked']} unblocked.");

        return self::SUCCESS;
    }
}
