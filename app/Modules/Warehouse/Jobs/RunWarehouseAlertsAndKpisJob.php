<?php

namespace App\Modules\Warehouse\Jobs;

use App\Modules\Warehouse\Contracts\WarehouseAlertAndKpiServiceContract;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class RunWarehouseAlertsAndKpisJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly string $mode = 'near_expiry', // near_expiry | monthly_levels | monthly_kpis
        private readonly ?string $periodOrDate = null,
    ) {}

    public function handle(WarehouseAlertAndKpiServiceContract $service): void
    {
        $branchIds = DB::table('branches')->where('is_active', true)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        foreach ($branchIds as $branchId) {
            if ($this->mode === 'monthly_levels') {
                $service->runMonthlyLevelReview($branchId);
            } elseif ($this->mode === 'monthly_kpis') {
                $ym = $this->periodOrDate ?? CarbonImmutable::now('Africa/Addis_Ababa')->format('Y-m');
                $service->computeMonthlyKpis($branchId, $ym);
            } else {
                $asOf = $this->periodOrDate !== null ? CarbonImmutable::parse($this->periodOrDate, 'Africa/Addis_Ababa') : null;
                $service->runNearExpiryAlerts($branchId, $asOf);
            }
        }
    }
}
