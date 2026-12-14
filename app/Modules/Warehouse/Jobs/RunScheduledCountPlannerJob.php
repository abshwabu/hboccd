<?php

namespace App\Modules\Warehouse\Jobs;

use App\Modules\Warehouse\Contracts\CountPlannerContract;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class RunScheduledCountPlannerJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly string $mode = 'daily_spot',
        private readonly ?string $plannedDate = null,
    ) {}

    public function handle(CountPlannerContract $planner): void
    {
        $branchIds = DB::table('branches')
            ->where('is_active', true)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($branchIds as $branchId) {
            if ($this->mode === 'weekly_section') {
                $planner->planWeeklySectionCount($branchId, $this->plannedDate);
            } else {
                $planner->planDailySpotCount($branchId, $this->plannedDate);
            }
        }
    }
}
