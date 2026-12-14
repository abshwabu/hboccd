<?php

namespace App\Modules\Empties\Jobs;

use App\Modules\Empties\Contracts\EmptiesReconciliationServiceContract;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunWeeklyEmptiesReconciliationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(EmptiesReconciliationServiceContract $reconciliation): void
    {
        $reconciliation->runWeeklyForAllBranches();
    }
}
