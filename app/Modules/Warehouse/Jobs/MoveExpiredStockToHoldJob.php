<?php

namespace App\Modules\Warehouse\Jobs;

use App\Modules\Warehouse\Contracts\QuarantineAndRecallServiceContract;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class MoveExpiredStockToHoldJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly ?string $asOfDate = null,
    ) {}

    public function handle(QuarantineAndRecallServiceContract $service): void
    {
        $asOf = $this->asOfDate !== null ? CarbonImmutable::parse($this->asOfDate, 'Africa/Addis_Ababa') : null;
        $branchIds = DB::table('branches')->where('is_active', true)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        foreach ($branchIds as $branchId) {
            $service->moveExpiredStockToHold($branchId, $asOf);
        }
    }
}
