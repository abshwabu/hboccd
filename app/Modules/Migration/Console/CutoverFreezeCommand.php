<?php

namespace App\Modules\Migration\Console;

use App\Modules\Migration\Contracts\CutoverServiceContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CutoverFreezeCommand extends Command
{
    protected $signature = 'erp:cutover:freeze {branch : Branch code} {--date= : Cut-over date (YYYY-MM-DD)}';

    protected $description = 'Freeze legacy transactions for a branch during the cut-over window.';

    public function handle(CutoverServiceContract $cutover): int
    {
        $code = strtoupper((string) $this->argument('branch'));
        $branchId = DB::table('branches')->where('code', $code)->value('id');

        if (! is_numeric($branchId)) {
            $this->error("Branch [{$code}] not found.");

            return self::FAILURE;
        }

        $date = (string) ($this->option('date') ?: now()->toDateString());
        $signoff = $cutover->freeze((int) $branchId, $date);

        $this->info("Branch [{$code}] frozen for cut-over date {$signoff->cutover_date->toDateString()} (signoff #{$signoff->id}).");

        return self::SUCCESS;
    }
}
