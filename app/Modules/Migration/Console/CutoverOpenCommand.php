<?php

namespace App\Modules\Migration\Console;

use App\Modules\Migration\Contracts\CutoverServiceContract;
use App\Modules\Migration\Models\CutoverSignoff;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CutoverOpenCommand extends Command
{
    protected $signature = 'erp:cutover:open {branch : Branch code}';

    protected $description = 'Unfreeze and open a branch for live operations after all four cut-over sign-offs.';

    public function handle(CutoverServiceContract $cutover): int
    {
        $code = strtoupper((string) $this->argument('branch'));
        $branchId = DB::table('branches')->where('code', $code)->value('id');

        if (! is_numeric($branchId)) {
            $this->error("Branch [{$code}] not found.");

            return self::FAILURE;
        }

        /** @var CutoverSignoff|null $signoff */
        $signoff = CutoverSignoff::withoutGlobalScopes()
            ->where('branch_id', (int) $branchId)
            ->orderByDesc('id')
            ->first();

        if ($signoff === null) {
            $this->error("No cut-over sign-off record found for branch [{$code}].");

            return self::FAILURE;
        }

        try {
            $cutover->open($signoff);
            $this->info("Branch [{$code}] is now LIVE.");

            return self::SUCCESS;
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
