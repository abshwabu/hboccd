<?php

namespace App\Modules\Warehouse\Services;

use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class StockQueryService implements StockQueryServiceContract
{
    public function formatQty(int $units, int $unitsPerCase): string
    {
        $pack = max(1, $unitsPerCase);
        $negative = $units < 0;
        $qty = Qty::fromUnits(abs($units), $pack);
        $cases = $qty->casesCount();
        $loose = $qty->loose();
        $prefix = $negative ? '-' : '';

        if ($cases === 0 && $loose === 0) {
            return '0 cs';
        }

        if ($loose === 0) {
            return "{$prefix}{$cases} cs";
        }

        if ($cases === 0) {
            return "{$prefix}{$loose} u";
        }

        return "{$prefix}{$cases} cs + {$loose} u";
    }

    public function bySku(int $branchId, ?string $status = null): array
    {
        $query = DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.quantity_units', '!=', 0);

        if ($status !== null) {
            $query->where('stock_balances.status', $status);
        }

        $rows = $query
            ->groupBy('products.id', 'products.code', 'products.name', 'products.units_per_case')
            ->orderBy('products.code')
            ->select([
                'products.id as product_id',
                'products.code as product_code',
                'products.name as product_name',
                'products.units_per_case',
                DB::raw('SUM(stock_balances.quantity_units) as quantity_units'),
            ])
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $units = (int) $row->quantity_units;
            $pack = (int) $row->units_per_case;
            $result[] = [
                'product_id' => (int) $row->product_id,
                'product_code' => (string) $row->product_code,
                'product_name' => (string) $row->product_name,
                'units_per_case' => $pack,
                'quantity_units' => $units,
                'qty_display' => $this->formatQty($units, $pack),
            ];
        }

        return $result;
    }

    public function byBatch(int $branchId, ?int $productId = null): array
    {
        $query = DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.quantity_units', '!=', 0);

        if ($productId !== null) {
            $query->where('stock_balances.product_id', $productId);
        }

        $rows = $query
            ->groupBy(
                'products.id',
                'products.code',
                'products.name',
                'products.units_per_case',
                'batches.id',
                'batches.batch_code',
                'batches.expiry_date',
                'batches.blocked_at',
            )
            ->orderBy('batches.expiry_date')
            ->orderBy('products.code')
            ->select([
                'products.id as product_id',
                'products.code as product_code',
                'products.name as product_name',
                'products.units_per_case',
                'batches.id as batch_id',
                'batches.batch_code',
                'batches.expiry_date',
                'batches.blocked_at',
                DB::raw('SUM(stock_balances.quantity_units) as quantity_units'),
            ])
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $units = (int) $row->quantity_units;
            $pack = (int) $row->units_per_case;
            $result[] = [
                'product_id' => (int) $row->product_id,
                'product_code' => (string) $row->product_code,
                'product_name' => (string) $row->product_name,
                'batch_id' => (int) $row->batch_id,
                'batch_code' => (string) $row->batch_code,
                'expiry_date' => substr((string) $row->expiry_date, 0, 10),
                'is_blocked' => $row->blocked_at !== null,
                'units_per_case' => $pack,
                'quantity_units' => $units,
                'qty_display' => $this->formatQty($units, $pack),
            ];
        }

        return $result;
    }

    public function byLocation(int $branchId, ?int $zoneId = null): array
    {
        $query = DB::table('stock_balances')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->join('zones', 'zones.id', '=', 'locations.zone_id')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.quantity_units', '!=', 0);

        if ($zoneId !== null) {
            $query->where('locations.zone_id', $zoneId);
        }

        $rows = $query
            ->groupBy(
                'locations.id',
                'locations.code',
                'zones.code',
                'products.id',
                'products.code',
                'products.units_per_case',
            )
            ->orderBy('locations.code')
            ->orderBy('products.code')
            ->select([
                'locations.id as location_id',
                'locations.code as location_code',
                'zones.code as zone_code',
                'products.id as product_id',
                'products.code as product_code',
                'products.units_per_case',
                DB::raw('SUM(stock_balances.quantity_units) as quantity_units'),
            ])
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $units = (int) $row->quantity_units;
            $pack = (int) $row->units_per_case;
            $result[] = [
                'location_id' => (int) $row->location_id,
                'location_code' => (string) $row->location_code,
                'zone_code' => (string) $row->zone_code,
                'product_id' => (int) $row->product_id,
                'product_code' => (string) $row->product_code,
                'units_per_case' => $pack,
                'quantity_units' => $units,
                'qty_display' => $this->formatQty($units, $pack),
            ];
        }

        return $result;
    }

    public function byStatus(int $branchId): array
    {
        $rows = DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.quantity_units', '!=', 0)
            ->groupBy('products.id', 'products.code', 'products.name', 'products.units_per_case', 'stock_balances.status')
            ->orderBy('products.code')
            ->orderBy('stock_balances.status')
            ->select([
                'products.id as product_id',
                'products.code as product_code',
                'products.name as product_name',
                'products.units_per_case',
                'stock_balances.status',
                DB::raw('SUM(stock_balances.quantity_units) as quantity_units'),
            ])
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $units = (int) $row->quantity_units;
            $pack = (int) $row->units_per_case;
            $result[] = [
                'product_id' => (int) $row->product_id,
                'product_code' => (string) $row->product_code,
                'product_name' => (string) $row->product_name,
                'status' => (string) $row->status,
                'units_per_case' => $pack,
                'quantity_units' => $units,
                'qty_display' => $this->formatQty($units, $pack),
            ];
        }

        return $result;
    }

    public function minMaxStatus(?int $branchId = null): array
    {
        $levelsQuery = DB::table('product_branch_levels')
            ->join('products', 'products.id', '=', 'product_branch_levels.product_id')
            ->orderBy('product_branch_levels.branch_id')
            ->orderBy('products.code')
            ->select([
                'product_branch_levels.branch_id',
                'products.id as product_id',
                'products.code as product_code',
                'products.name as product_name',
                'products.units_per_case',
                'product_branch_levels.min_level_units',
                'product_branch_levels.max_level_units',
            ]);

        if ($branchId !== null) {
            $levelsQuery->where('product_branch_levels.branch_id', $branchId);
        }

        $levels = $levelsQuery->get();

        $availQuery = DB::table('stock_balances')
            ->where('status', StockStatus::AVAILABLE)
            ->groupBy('branch_id', 'product_id')
            ->select(['branch_id', 'product_id', DB::raw('SUM(quantity_units) as avail_units')]);

        if ($branchId !== null) {
            $availQuery->where('branch_id', $branchId);
        }

        /** @var array<string, int> $availMap */
        $availMap = [];
        foreach ($availQuery->get() as $a) {
            $availMap["{$a->branch_id}:{$a->product_id}"] = (int) $a->avail_units;
        }

        $result = [];
        foreach ($levels as $lvl) {
            $bId = (int) $lvl->branch_id;
            $pId = (int) $lvl->product_id;
            $pack = (int) $lvl->units_per_case;
            $avail = $availMap["{$bId}:{$pId}"] ?? 0;
            $min = (int) $lvl->min_level_units;
            $max = (int) $lvl->max_level_units;

            $flag = 'ok';
            if ($min > 0 && $avail < $min) {
                $flag = 'low';
            } elseif ($max > 0 && $avail > $max) {
                $flag = 'over';
            }

            $result[] = [
                'branch_id' => $bId,
                'product_id' => $pId,
                'product_code' => (string) $lvl->product_code,
                'product_name' => (string) $lvl->product_name,
                'units_per_case' => $pack,
                'available_units' => $avail,
                'available_display' => $this->formatQty($avail, $pack),
                'min_level_units' => $min,
                'min_display' => $this->formatQty($min, $pack),
                'max_level_units' => $max,
                'max_display' => $this->formatQty($max, $pack),
                'flag' => $flag,
            ];
        }

        return $result;
    }

    public function stockNearExpiry(int $days, ?int $branchId = null, ?CarbonInterface $asOf = null): array
    {
        $today = $asOf !== null
            ? CarbonImmutable::instance($asOf)->startOfDay()
            : CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        $cutoff = $today->addDays(max(0, $days))->toDateString();

        $query = DB::table('stock_balances')
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.quantity_units', '>', 0)
            ->where('stock_balances.status', '!=', StockStatus::WRITTEN_OFF)
            ->whereDate('batches.expiry_date', '<=', $cutoff);

        if ($branchId !== null) {
            $query->where('stock_balances.branch_id', $branchId);
        }

        $rows = $query
            ->groupBy(
                'stock_balances.branch_id',
                'products.id',
                'products.code',
                'products.name',
                'products.units_per_case',
                'batches.id',
                'batches.batch_code',
                'batches.expiry_date',
            )
            ->orderBy('batches.expiry_date')
            ->select([
                'stock_balances.branch_id',
                'products.id as product_id',
                'products.code as product_code',
                'products.name as product_name',
                'products.units_per_case',
                'batches.id as batch_id',
                'batches.batch_code',
                'batches.expiry_date',
                DB::raw('SUM(stock_balances.quantity_units) as quantity_units'),
            ])
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $expiryStr = substr((string) $row->expiry_date, 0, 10);
            $expiry = CarbonImmutable::parse($expiryStr, 'Africa/Addis_Ababa')->startOfDay();
            $daysRem = (int) $today->diffInDays($expiry, false);
            $units = (int) $row->quantity_units;
            $pack = (int) $row->units_per_case;

            $result[] = [
                'branch_id' => (int) $row->branch_id,
                'product_id' => (int) $row->product_id,
                'product_code' => (string) $row->product_code,
                'product_name' => (string) $row->product_name,
                'batch_id' => (int) $row->batch_id,
                'batch_code' => (string) $row->batch_code,
                'expiry_date' => $expiryStr,
                'days_remaining' => $daysRem,
                'is_expired' => $daysRem <= 0,
                'quantity_units' => $units,
                'qty_display' => $this->formatQty($units, $pack),
            ];
        }

        return $result;
    }

    public function belowMin(?int $branchId = null): array
    {
        return array_values(array_filter(
            $this->minMaxStatus($branchId),
            static fn (array $row): bool => $row['flag'] === 'low',
        ));
    }

    public function aboveMax(?int $branchId = null): array
    {
        return array_values(array_filter(
            $this->minMaxStatus($branchId),
            static fn (array $row): bool => $row['flag'] === 'over',
        ));
    }
}
