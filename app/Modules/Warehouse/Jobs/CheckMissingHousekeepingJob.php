<?php

namespace App\Modules\Warehouse\Jobs;

use App\Modules\Warehouse\Contracts\HousekeepingServiceContract;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class CheckMissingHousekeepingJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly ?string $date = null,
    ) {}

    public function handle(HousekeepingServiceContract $service): void
    {
        $branchIds = DB::table('branches')->where('is_active', true)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        foreach ($branchIds as $branchId) {
            $service->alertIfMissing($branchId, $this->date);
        }
    }
}
