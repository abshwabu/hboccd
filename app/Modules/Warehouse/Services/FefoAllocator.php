<?php

namespace App\Modules\Warehouse\Services;

use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\DTOs\FefoAllocationLine;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\Zone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FefoAllocator implements FefoAllocatorContract
{
    /**
     * @param  array{
     *     as_of?: CarbonInterface|string|null,
     *     allow_partial?: bool,
     *     lock?: bool,
     *     min_remaining_shelf_life_days?: int|null,
     * }  $options
     * @return list<FefoAllocationLine>
     */
    public function allocate(int $productId, int $qtyUnits, int $branchId, array $options = []): array
    {
        if ($qtyUnits <= 0) {
            throw new InvalidArgumentException("Allocation quantity must be positive (got {$qtyUnits}).");
        }

        $asOf = $this->normalizeDate($options['as_of'] ?? null);
        $minDays = isset($options['min_remaining_shelf_life_days'])
            ? max(0, $options['min_remaining_shelf_life_days'])
            : 0;
        $minExpiryCutoff = $asOf->addDays($minDays)->toDateString();
        $allowPartial = (bool) ($options['allow_partial'] ?? false);
        $lock = (bool) ($options['lock'] ?? false);

        // Subquery computing oldest positive receipt timestamp per (branch, product, batch, location)
        $receiptSub = DB::table('stock_ledger')
            ->select([
                'branch_id',
                'product_id',
                'batch_id',
                'location_id',
                DB::raw('MIN(posted_at) as first_received_at'),
            ])
            ->where('qty_delta_units', '>', 0)
            ->groupBy('branch_id', 'product_id', 'batch_id', 'location_id');

        $query = DB::table('stock_balances')
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->join('zones', 'zones.id', '=', 'locations.zone_id')
            ->leftJoinSub($receiptSub, 'first_receipts', static function ($join): void {
                $join->on('first_receipts.branch_id', '=', 'stock_balances.branch_id')
                    ->on('first_receipts.product_id', '=', 'stock_balances.product_id')
                    ->on('first_receipts.batch_id', '=', 'stock_balances.batch_id')
                    ->on('first_receipts.location_id', '=', 'stock_balances.location_id');
            })
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.product_id', $productId)
            ->where('stock_balances.status', StockStatus::AVAILABLE)
            ->where('stock_balances.quantity_units', '>', 0)
            ->whereNull('batches.blocked_at')
            ->whereDate('batches.expiry_date', '>', $minExpiryCutoff)
            ->where('locations.status', Location::STATUS_ACTIVE)
            ->whereNotIn('zones.type', [
                Zone::TYPE_QUARANTINE,
                Zone::TYPE_EXPIRED_HOLD,
                Zone::TYPE_RETURNS,
                Zone::TYPE_EMPTIES,
            ])
            ->orderBy('batches.expiry_date')
            ->orderByRaw('COALESCE(first_receipts.first_received_at, batches.created_at) ASC')
            ->orderBy('locations.pick_priority')
            ->orderBy('batches.id')
            ->orderBy('locations.id')
            ->select([
                'stock_balances.batch_id',
                'batches.batch_code',
                'batches.expiry_date',
                'stock_balances.location_id',
                'locations.code as location_code',
                'locations.pick_priority',
                'stock_balances.quantity_units',
                'first_receipts.first_received_at',
            ]);

        if ($lock) {
            $query->lockForUpdate();
        }

        $candidates = $query->get();

        $remaining = $qtyUnits;
        $lines = [];

        foreach ($candidates as $row) {
            if ($remaining <= 0) {
                break;
            }

            $available = (int) $row->quantity_units;
            if ($available <= 0) {
                continue;
            }

            $take = min($remaining, $available);

            $lines[] = new FefoAllocationLine(
                branchId: $branchId,
                productId: $productId,
                batchId: (int) $row->batch_id,
                batchCode: (string) $row->batch_code,
                locationId: (int) $row->location_id,
                locationCode: (string) $row->location_code,
                qtyUnits: $take,
                expiryDate: substr((string) $row->expiry_date, 0, 10),
                firstReceivedAt: $row->first_received_at !== null ? (string) $row->first_received_at : null,
                pickPriority: (int) $row->pick_priority,
            );

            $remaining -= $take;
        }

        if ($remaining > 0 && ! $allowPartial) {
            throw new DomainException(
                "Insufficient sellable non-expired stock for product #{$productId} in branch #{$branchId}: short by {$remaining} unit(s)."
            );
        }

        return $lines;
    }

    private function normalizeDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date === null) {
            return CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        }

        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->startOfDay();
        }

        return CarbonImmutable::parse($date, 'Africa/Addis_Ababa')->startOfDay();
    }
}
