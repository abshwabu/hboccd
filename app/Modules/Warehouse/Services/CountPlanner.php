<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Models\CountLine;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\Zone;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CountPlanner implements CountPlannerContract
{
    public const int MIN_SPOT_FAST_MOVERS = 10;

    public function __construct(
        private readonly DocumentNumberContract $numbers,
        private readonly AccessServiceContract $access,
        private readonly SettingsContract $settings,
    ) {}

    public function planDailySpotCount(
        int $branchId,
        CarbonInterface|string|null $plannedDate = null,
        ?User $creator = null,
    ): CountSession {
        $date = $this->parseDate($plannedDate);

        // Idempotent per branch + day
        /** @var CountSession|null $existing */
        $existing = CountSession::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('type', CountSession::TYPE_SPOT)
            ->whereDate('planned_date', $date->toDateString())
            ->first();

        if ($existing !== null) {
            return $existing->load('lines');
        }

        // 1. Rank active SKUs by 30-day net issue volume from append-only stock_ledger
        $since = $date->subDays(30)->startOfDay();
        $issueRows = DB::table('stock_ledger')
            ->where('branch_id', $branchId)
            ->where('posted_at', '>=', $since)
            ->groupBy('product_id', 'document_type', 'document_id')
            ->havingRaw('SUM(qty_delta_units) < 0')
            ->selectRaw('product_id, ABS(SUM(qty_delta_units)) as issued_units')
            ->get();

        $issuesByProduct = [];
        foreach ($issueRows as $row) {
            $pId = (int) $row->product_id;
            $issuesByProduct[$pId] = ($issuesByProduct[$pId] ?? 0) + (int) $row->issued_units;
        }

        // 2. Compute landed cost proxy per active SKU from price_components (BigDecimal, no floats)
        $activeProductIds = DB::table('products')
            ->where('status', 'active')
            ->where('is_returnable', false)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $costByProduct = [];
        $priceRows = DB::table('price_components')
            ->whereIn('product_id', $activeProductIds)
            ->orderByDesc('effective_from')
            ->get(['product_id', 'bottler_unit_price', 'service_charge_per_case']);

        foreach ($priceRows as $pr) {
            $pId = (int) $pr->product_id;
            if (! array_key_exists($pId, $costByProduct)) {
                $unit = BigDecimal::of((string) $pr->bottler_unit_price);
                $svc = BigDecimal::of((string) ($pr->service_charge_per_case ?? '0'));
                $costByProduct[$pId] = $unit->plus($svc);
            }
        }

        $highValueSetting = null;
        try {
            $highValueSetting = $this->settings->get('high_value_sku_cost', $branchId);
        } catch (\Throwable) {
            // Optional setting — falls back to default 600.00 ETB/case
        }
        $highValueThreshold = is_numeric($highValueSetting)
            ? BigDecimal::of((string) $highValueSetting)
            : BigDecimal::of('600.00');

        // Sort active SKUs by 30-day issues DESC, then landed cost DESC
        $rankedFastMovers = $activeProductIds;
        usort($rankedFastMovers, static function (int $a, int $b) use ($issuesByProduct, $costByProduct): int {
            $cmpIssues = ($issuesByProduct[$b] ?? 0) <=> ($issuesByProduct[$a] ?? 0);
            if ($cmpIssues !== 0) {
                return $cmpIssues;
            }

            $costA = $costByProduct[$a] ?? BigDecimal::of('0');
            $costB = $costByProduct[$b] ?? BigDecimal::of('0');

            return $costB->compareTo($costA);
        });

        $fastMoverIds = array_slice($rankedFastMovers, 0, self::MIN_SPOT_FAST_MOVERS);

        // Plus ALL high-value items (landed cost >= threshold)
        $highValueIds = [];
        foreach ($activeProductIds as $pId) {
            $cost = $costByProduct[$pId] ?? BigDecimal::of('0');
            if ($cost->isGreaterThanOrEqualTo($highValueThreshold)) {
                $highValueIds[] = $pId;
            }
        }

        $selectedProductIds = array_values(array_unique(array_merge($fastMoverIds, $highValueIds)));

        return $this->createSessionWithProductLines(
            branchId: $branchId,
            type: CountSession::TYPE_SPOT,
            plannedDate: $date,
            zoneId: null,
            witness: null,
            productIds: $selectedProductIds,
            creator: $creator,
            notes: 'Scheduled daily spot count (top 10 fast movers + high-value SKUs).',
        );
    }

    public function planWeeklySectionCount(
        int $branchId,
        CarbonInterface|string|null $plannedDate = null,
        ?User $creator = null,
    ): CountSession {
        $date = $this->parseDate($plannedDate);

        $zones = Zone::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get();

        if ($zones->isEmpty()) {
            throw new DomainException("No active warehouse zones found for branch #{$branchId}.");
        }

        $lastZoneId = CountSession::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('type', CountSession::TYPE_WEEKLY_SECTION)
            ->orderByDesc('id')
            ->value('zone_id');

        $selectedZone = $zones->first();
        if (is_numeric($lastZoneId)) {
            $zoneIds = $zones->pluck('id')->values()->all();
            $idx = array_search((int) $lastZoneId, $zoneIds, true);
            $nextIdx = $idx === false ? 0 : ($idx + 1) % count($zoneIds);
            $selectedZone = $zones->get($nextIdx) ?? $zones->first();
        }

        /** @var Zone $selectedZone */
        return $this->createSessionForZones(
            branchId: $branchId,
            type: CountSession::TYPE_WEEKLY_SECTION,
            plannedDate: $date,
            zoneIds: [$selectedZone->id],
            primaryZoneId: $selectedZone->id,
            witness: null,
            creator: $creator,
            notes: "Weekly zone rotation count: {$selectedZone->name} ({$selectedZone->type}).",
        );
    }

    public function planMonthlyFullCount(
        int $branchId,
        User $witness,
        CarbonInterface|string|null $plannedDate = null,
        ?User $creator = null,
    ): CountSession {
        $this->assertValidWitness($witness, $branchId);
        $date = $this->parseDate($plannedDate);

        // Finished goods + empties area (all active warehouse zones)
        $zoneIds = Zone::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $session = $this->createSessionForZones(
            branchId: $branchId,
            type: CountSession::TYPE_MONTHLY_FULL,
            plannedDate: $date,
            zoneIds: $zoneIds,
            primaryZoneId: null,
            witness: $witness,
            creator: $creator,
            notes: 'Monthly full stock count (finished goods + empties area).',
        );

        // Expose empties area returnable lines (bottles, crates, pallets) via Module 08 contract
        if (app()->bound(EmptiesServiceContract::class)) {
            $emptiesLines = app(EmptiesServiceContract::class)->depotCountLines($branchId);
            foreach ($emptiesLines as $el) {
                CountLine::query()->create([
                    'session_id' => $session->id,
                    'product_id' => null,
                    'returnable_item_id' => $el['returnable_item_id'],
                    'batch_id' => null,
                    'location_id' => null,
                    'system_units' => null,
                ]);
            }
        }

        return $session->refresh()->load('lines');
    }

    public function createManualCount(
        int $branchId,
        string $type,
        CarbonInterface|string $plannedDate,
        ?int $zoneId,
        ?User $witness,
        array $productIds,
        User $creator,
        ?string $notes = null,
    ): CountSession {
        if (! $this->access->can($creator, 'warehouse.counts.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to create stock count sessions.');
        }

        if (! in_array($type, CountSession::TYPES, true)) {
            throw new InvalidArgumentException("Invalid count session type [{$type}].");
        }

        if ($type === CountSession::TYPE_MONTHLY_FULL) {
            if ($witness === null) {
                throw new DomainException('Monthly full count requires a Finance or Quality witness.');
            }
            $this->assertValidWitness($witness, $branchId);
        } elseif ($witness !== null) {
            $this->assertValidWitness($witness, $branchId);
        }

        $date = $this->parseDate($plannedDate);

        if ($productIds !== []) {
            return $this->createSessionWithProductLines(
                branchId: $branchId,
                type: $type,
                plannedDate: $date,
                zoneId: $zoneId,
                witness: $witness,
                productIds: $productIds,
                creator: $creator,
                notes: $notes,
            );
        }

        $zoneIds = $zoneId !== null
            ? [$zoneId]
            : Zone::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->whereNull('archived_at')
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

        return $this->createSessionForZones(
            branchId: $branchId,
            type: $type,
            plannedDate: $date,
            zoneIds: $zoneIds,
            primaryZoneId: $zoneId,
            witness: $witness,
            creator: $creator,
            notes: $notes,
        );
    }

    private function assertValidWitness(User $witness, int $branchId): void
    {
        $allowedRoleIds = DB::table('roles')
            ->whereIn('name', ['Finance/Accountant', 'Quality and Safety Officer'])
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $hasWitnessRole = DB::table('role_assignments')
            ->where('user_id', $witness->id)
            ->whereIn('role_id', $allowedRoleIds)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->exists();

        if (! $hasWitnessRole) {
            throw new AuthorizationException('Count witness must hold either Finance/Accountant or Quality and Safety Officer role.');
        }
    }

    /**
     * @param  list<int>  $productIds
     */
    private function createSessionWithProductLines(
        int $branchId,
        string $type,
        CarbonImmutable $plannedDate,
        ?int $zoneId,
        ?User $witness,
        array $productIds,
        ?User $creator,
        ?string $notes,
    ): CountSession {
        return DB::transaction(function () use ($branchId, $type, $plannedDate, $zoneId, $witness, $productIds, $creator, $notes): CountSession {
            $countNo = $this->numbers->next('stock_count', $branchId);

            /** @var CountSession $session */
            $session = CountSession::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'count_no' => $countNo,
                'type' => $type,
                'planned_date' => $plannedDate->toDateString(),
                'zone_id' => $zoneId,
                'witness_user_id' => $witness?->id,
                'status' => CountSession::STATUS_PLANNED,
                'created_by' => $creator?->id,
                'notes' => $notes,
            ]);

            foreach ($productIds as $productId) {
                $slots = DB::table('stock_balances')
                    ->where('branch_id', $branchId)
                    ->where('product_id', $productId)
                    ->where('quantity_units', '>', 0)
                    ->select('product_id', 'batch_id', 'location_id')
                    ->distinct()
                    ->get();

                if ($slots->isEmpty()) {
                    CountLine::query()->create([
                        'session_id' => $session->id,
                        'product_id' => $productId,
                        'batch_id' => null,
                        'location_id' => null,
                        'system_units' => null,
                    ]);
                } else {
                    foreach ($slots as $slot) {
                        CountLine::query()->create([
                            'session_id' => $session->id,
                            'product_id' => (int) $slot->product_id,
                            'batch_id' => (int) $slot->batch_id,
                            'location_id' => (int) $slot->location_id,
                            'system_units' => null,
                        ]);
                    }
                }
            }

            return $session->load('lines');
        });
    }

    /**
     * @param  list<int>  $zoneIds
     */
    private function createSessionForZones(
        int $branchId,
        string $type,
        CarbonImmutable $plannedDate,
        array $zoneIds,
        ?int $primaryZoneId,
        ?User $witness,
        ?User $creator,
        ?string $notes,
    ): CountSession {
        return DB::transaction(function () use ($branchId, $type, $plannedDate, $zoneIds, $primaryZoneId, $witness, $creator, $notes): CountSession {
            $countNo = $this->numbers->next('stock_count', $branchId);

            /** @var CountSession $session */
            $session = CountSession::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'count_no' => $countNo,
                'type' => $type,
                'planned_date' => $plannedDate->toDateString(),
                'zone_id' => $primaryZoneId,
                'witness_user_id' => $witness?->id,
                'status' => CountSession::STATUS_PLANNED,
                'created_by' => $creator?->id,
                'notes' => $notes,
            ]);

            $locationIds = DB::table('locations')
                ->where('branch_id', $branchId)
                ->whereIn('zone_id', $zoneIds)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($locationIds !== []) {
                $slots = DB::table('stock_balances')
                    ->where('branch_id', $branchId)
                    ->whereIn('location_id', $locationIds)
                    ->where('quantity_units', '>', 0)
                    ->select('product_id', 'batch_id', 'location_id')
                    ->distinct()
                    ->get();

                foreach ($slots as $slot) {
                    CountLine::query()->create([
                        'session_id' => $session->id,
                        'product_id' => (int) $slot->product_id,
                        'batch_id' => (int) $slot->batch_id,
                        'location_id' => (int) $slot->location_id,
                        'system_units' => null,
                    ]);
                }
            }

            return $session->load('lines');
        });
    }

    private function parseDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->setTimezone('Africa/Addis_Ababa');
        }

        if (is_string($date) && trim($date) !== '') {
            return CarbonImmutable::parse($date, 'Africa/Addis_Ababa');
        }

        return CarbonImmutable::now('Africa/Addis_Ababa');
    }
}
