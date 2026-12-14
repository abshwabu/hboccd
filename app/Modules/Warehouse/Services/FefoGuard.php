<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Warehouse\Contracts\FefoGuardContract;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\FefoOverride;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\Zone;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FefoGuard implements FefoGuardContract
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function assertRelease(
        int $branchId,
        int $batchId,
        int $qtyUnits,
        ?User $supervisor = null,
        ?string $overrideReason = null,
        ?string $documentType = null,
        ?int $documentId = null,
        ?CarbonInterface $asOf = null,
    ): ?FefoOverride {
        if ($qtyUnits <= 0) {
            throw new InvalidArgumentException("Release quantity must be positive (got {$qtyUnits}).");
        }

        /** @var Batch|null $batch */
        $batch = Batch::query()->find($batchId);
        if ($batch === null) {
            throw new DomainException("Batch #{$batchId} not found.");
        }

        $today = $asOf !== null
            ? CarbonImmutable::instance($asOf)->startOfDay()
            : CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        $todayString = $today->toDateString();

        if ($batch->isBlocked()) {
            throw new DomainException("Batch [{$batch->batch_code}] is blocked and cannot be released.");
        }

        if ($batch->isExpired($today)) {
            throw new DomainException("Batch [{$batch->batch_code}] is expired (expiry {$batch->expiry_date->toDateString()}) and cannot be released even with supervisor override.");
        }

        // Check whether any strictly older (earlier expiry) non-expired, non-blocked available batch exists in this branch
        /** @var object{batch_id: int, batch_code: string, expiry_date: string}|null $older */
        $older = DB::table('stock_balances')
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->join('zones', 'zones.id', '=', 'locations.zone_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.product_id', $batch->product_id)
            ->where('stock_balances.status', StockStatus::AVAILABLE)
            ->where('stock_balances.quantity_units', '>', 0)
            ->where('batches.id', '!=', $batch->id)
            ->whereNull('batches.blocked_at')
            ->whereDate('batches.expiry_date', '>', $todayString)
            ->whereDate('batches.expiry_date', '<', $batch->expiry_date->toDateString())
            ->where('locations.status', Location::STATUS_ACTIVE)
            ->whereNotIn('zones.type', [
                Zone::TYPE_QUARANTINE,
                Zone::TYPE_EXPIRED_HOLD,
                Zone::TYPE_RETURNS,
                Zone::TYPE_EMPTIES,
            ])
            ->orderBy('batches.expiry_date')
            ->select(['batches.id as batch_id', 'batches.batch_code', 'batches.expiry_date'])
            ->first();

        if ($older === null) {
            return null;
        }

        $reason = trim((string) $overrideReason);
        if ($supervisor === null || $reason === '') {
            $olderExpiry = substr((string) $older->expiry_date, 0, 10);

            throw new DomainException(
                "FEFO violation: cannot release batch [{$batch->batch_code}] (expiry {$batch->expiry_date->toDateString()}) while older available batch [{$older->batch_code}] (expiry {$olderExpiry}) exists. Supervisor override with reason is required."
            );
        }

        if (! $this->access->can($supervisor, 'warehouse.stock.approve', $branchId)) {
            throw new AuthorizationException('Supervisor lacks [warehouse.stock.approve] permission to override FEFO.');
        }

        /** @var FefoOverride $override */
        $override = FefoOverride::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'product_id' => $batch->product_id,
            'released_batch_id' => $batch->id,
            'older_batch_id' => (int) $older->batch_id,
            'qty_units' => $qtyUnits,
            'supervisor_id' => $supervisor->id,
            'reason' => $reason,
            'document_type' => $documentType,
            'document_id' => $documentId,
            'overridden_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ]);

        return $override;
    }

    /**
     * @return array{total_releases: int, override_count: int, compliance_pct: string}
     */
    public function complianceSummary(int $branchId, CarbonInterface $from, CarbonInterface $to): array
    {
        $totalReleases = DB::table('stock_ledger')
            ->where('branch_id', $branchId)
            ->where('qty_delta_units', '<', 0)
            ->whereIn('status', [StockStatus::AVAILABLE, StockStatus::RESERVED])
            ->whereNull('reversal_of_id')
            ->whereBetween('posted_at', [$from, $to])
            ->count();

        $overrideCount = DB::table('fefo_overrides')
            ->where('branch_id', $branchId)
            ->whereBetween('overridden_at', [$from, $to])
            ->count();

        if ($totalReleases === 0) {
            return [
                'total_releases' => 0,
                'override_count' => $overrideCount,
                'compliance_pct' => $overrideCount === 0 ? '100.00' : '0.00',
            ];
        }

        $compliant = max(0, $totalReleases - $overrideCount);
        $pct = Rounding::money(
            BigDecimal::of($compliant)
                ->multipliedBy(100)
                ->dividedBy($totalReleases, 6, RoundingMode::HalfUp)
        );

        return [
            'total_releases' => $totalReleases,
            'override_count' => $overrideCount,
            'compliance_pct' => (string) $pct,
        ];
    }
}
