<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Purchasing\Contracts\ReplenishmentPromotionProvider;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\DTOs\ReplenishmentSuggestionDTO;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\ReplenishmentFlag;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReplenishmentSuggester implements ReplenishmentSuggesterContract
{
    public const int DEFAULT_WINDOW_DAYS = 30;

    public const int DEFAULT_LEAD_TIME_DAYS = 5;

    public function __construct(
        private readonly ReplenishmentPromotionProvider $promotions,
        private readonly SettingsContract $settings,
        private readonly DocumentNumberContract $numbers,
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    /**
     * @param  array{window_days?: int, lead_time_days?: int, as_of?: CarbonInterface|string|null}  $options
     * @return list<ReplenishmentSuggestionDTO>
     */
    public function suggestForBranch(int $branchId, array $options = []): array
    {
        $asOf = $this->normalizeDate($options['as_of'] ?? null);
        $windowDays = max(1, $options['window_days'] ?? $this->settingInt('replenishment_lookback_days', $branchId, self::DEFAULT_WINDOW_DAYS));
        $leadTimeDays = max(1, $options['lead_time_days'] ?? $this->settingInt('replenishment_lead_time_days', $branchId, self::DEFAULT_LEAD_TIME_DAYS));
        $windowStart = $asOf->subDays($windowDays);

        // Active full_goods products
        $products = DB::table('products')
            ->join('product_categories', 'product_categories.id', '=', 'products.category_id')
            ->where('products.status', 'active')
            ->where('product_categories.type', 'full_goods')
            ->orderBy('products.code')
            ->get([
                'products.id',
                'products.code',
                'products.name',
                'products.units_per_case',
            ]);

        if ($products->isEmpty()) {
            return [];
        }

        // Min/max levels from Module 02
        /** @var array<int, object{min_level_units: int, max_level_units: int}> $levelsMap */
        $levelsMap = [];
        foreach (DB::table('product_branch_levels')->where('branch_id', $branchId)->get(['product_id', 'min_level_units', 'max_level_units']) as $lvl) {
            $levelsMap[(int) $lvl->product_id] = $lvl;
        }

        // Available & in_transit stock from Module 04
        /** @var array<int, int> $availMap */
        $availMap = [];
        /** @var array<int, int> $transitMap */
        $transitMap = [];
        $balances = DB::table('stock_balances')
            ->where('branch_id', $branchId)
            ->whereIn('status', [StockStatus::AVAILABLE, StockStatus::IN_TRANSIT])
            ->groupBy('product_id', 'status')
            ->select(['product_id', 'status', DB::raw('SUM(quantity_units) as qty')])
            ->get();

        foreach ($balances as $bal) {
            $pId = (int) $bal->product_id;
            if ($bal->status === StockStatus::AVAILABLE) {
                $availMap[$pId] = (int) $bal->qty;
            } elseif ($bal->status === StockStatus::IN_TRANSIT) {
                $transitMap[$pId] = (int) $bal->qty;
            }
        }

        // Total net outward issues over lookback window from append-only stock_ledger
        // Grouping by (product_id, document_type, document_id) naturally cancels internal transfers, reservations, and status changes (net delta = 0).
        /** @var array<int, int> $issuedMap */
        $issuedMap = [];
        $docNets = DB::table('stock_ledger')
            ->where('branch_id', $branchId)
            ->where('posted_at', '>=', $windowStart->toDateTimeString())
            ->where('posted_at', '<=', $asOf->endOfDay()->toDateTimeString())
            ->groupBy('product_id', 'document_type', 'document_id')
            ->havingRaw('SUM(qty_delta_units) < 0')
            ->select(['product_id', DB::raw('SUM(qty_delta_units) as net_delta')])
            ->get();

        foreach ($docNets as $docNet) {
            $pId = (int) $docNet->product_id;
            $issuedMap[$pId] = ($issuedMap[$pId] ?? 0) + abs((int) $docNet->net_delta);
        }

        // Manual urgent flags
        /** @var array<int, object{is_urgent: mixed, urgent_cases: int, note: ?string}> $flagsMap */
        $flagsMap = [];
        foreach (DB::table('replenishment_flags')->where('branch_id', $branchId)->get(['product_id', 'is_urgent', 'urgent_cases', 'note']) as $flag) {
            $flagsMap[(int) $flag->product_id] = $flag;
        }

        $suggestions = [];

        foreach ($products as $prod) {
            $productId = (int) $prod->id;
            $pack = max(1, (int) $prod->units_per_case);
            $avail = $availMap[$productId] ?? 0;
            $inTransit = $transitMap[$productId] ?? 0;
            $effectiveStock = $avail + $inTransit;

            $minUnits = isset($levelsMap[$productId]) ? (int) $levelsMap[$productId]->min_level_units : 0;
            $maxUnits = isset($levelsMap[$productId]) ? (int) $levelsMap[$productId]->max_level_units : 0;

            $issuedUnits = $issuedMap[$productId] ?? 0;
            $avgDaily = Rounding::money(
                BigDecimal::of($issuedUnits)->dividedBy($windowDays, 6, RoundingMode::HalfUp),
            );
            $velocityDemandUnits = $avgDaily
                ->multipliedBy($leadTimeDays)
                ->toScale(0, RoundingMode::Ceiling)
                ->toInt();

            $promoUnits = max(0, $this->promotions->extraUnits($productId, $branchId, $asOf));

            $flagRow = $flagsMap[$productId] ?? null;
            $isUrgent = $flagRow !== null && (bool) $flagRow->is_urgent;
            $urgentCases = $flagRow !== null ? (int) $flagRow->urgent_cases : 0;

            $reasons = [];
            if ($minUnits > 0 && $effectiveStock < $minUnits) {
                $reasons[] = 'Below min level';
            }
            if ($velocityDemandUnits > 0 && $effectiveStock < $velocityDemandUnits) {
                $reasons[] = "High issue velocity ({$avgDaily}/day)";
            }
            if ($promoUnits > 0) {
                $reasons[] = 'Active promotion demand';
            }
            if ($isUrgent) {
                $reasons[] = 'Manual urgent flag';
            }

            if ($reasons === []) {
                continue;
            }

            $baseTarget = max($maxUnits, $minUnits + $velocityDemandUnits);
            $targetUnits = $baseTarget + $promoUnits;
            $shortageUnits = max(0, $targetUnits - $effectiveStock);

            $suggestedCases = $shortageUnits > 0
                ? intdiv($shortageUnits + $pack - 1, $pack)
                : 0;

            if ($isUrgent && $urgentCases > 0) {
                $suggestedCases = max($suggestedCases, $urgentCases);
            }

            if ($suggestedCases <= 0 && $isUrgent) {
                $suggestedCases = 1;
            }

            if ($suggestedCases <= 0) {
                continue;
            }

            $suggestions[] = new ReplenishmentSuggestionDTO(
                branchId: $branchId,
                productId: $productId,
                productCode: (string) $prod->code,
                productName: (string) $prod->name,
                unitsPerCase: $pack,
                availableUnits: $avail,
                inTransitUnits: $inTransit,
                minLevelUnits: $minUnits,
                maxLevelUnits: $maxUnits,
                avgDailyIssueUnits: $avgDaily,
                promoExtraUnits: $promoUnits,
                isUrgent: $isUrgent,
                suggestedCases: $suggestedCases,
                reasons: $reasons,
            );
        }

        usort($suggestions, static function (ReplenishmentSuggestionDTO $a, ReplenishmentSuggestionDTO $b): int {
            if ($a->isUrgent !== $b->isUrgent) {
                return $a->isUrgent ? -1 : 1;
            }

            return $b->suggestedCases <=> $a->suggestedCases;
        });

        return $suggestions;
    }

    public function setUrgentFlag(
        int $branchId,
        int $productId,
        bool $isUrgent,
        int $urgentCases = 0,
        ?string $note = null,
        ?User $user = null,
    ): ReplenishmentFlag {
        /** @var ReplenishmentFlag $flag */
        $flag = ReplenishmentFlag::withoutGlobalScopes()->updateOrCreate(
            ['branch_id' => $branchId, 'product_id' => $productId],
            [
                'is_urgent' => $isUrgent,
                'urgent_cases' => max(0, $urgentCases),
                'note' => $note,
                'flagged_by' => $user?->id,
            ],
        );

        return $flag;
    }

    /**
     * @param  list<array{product_id: int, qty_cases: int}>  $items
     */
    public function createDraftPo(
        int $branchId,
        array $items,
        User $user,
        ?int $supplierId = null,
        ?string $notes = null,
    ): PurchaseOrder {
        if (! $this->access->can($user, 'purchasing.purchase_orders.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to create purchase orders.');
        }

        if ($items === []) {
            throw new InvalidArgumentException('At least one product line is required to create a draft PO.');
        }

        $resolvedSupplierId = $supplierId ?? $this->defaultBottlerSupplierId();

        return DB::transaction(function () use ($branchId, $items, $user, $resolvedSupplierId, $notes): PurchaseOrder {
            $poNo = $this->numbers->next('purchase_order', $branchId);
            $asOf = CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();

            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'po_no' => $poNo,
                'supplier_id' => $resolvedSupplierId,
                'status' => PurchaseOrder::STATUS_DRAFT,
                'prepared_by' => $user->id,
                'notes' => $notes ?? 'Created from replenishment suggestions',
            ]);

            foreach ($items as $item) {
                $qtyCases = (int) $item['qty_cases'];
                if ($qtyCases <= 0) {
                    throw new InvalidArgumentException('Purchase order line qty_cases must be positive.');
                }

                // Populate current approved price component snapshot if available
                $component = DB::table('price_components')
                    ->where('product_id', $item['product_id'])
                    ->whereNotNull('approved_by')
                    ->whereDate('effective_from', '<=', $asOf)
                    ->where(static function ($q) use ($asOf): void {
                        $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOf);
                    })
                    ->orderByDesc('effective_from')
                    ->first(['bottler_unit_price', 'service_charge_per_case']);

                PurchaseOrderLine::query()->create([
                    'purchase_order_id' => $po->id,
                    'product_id' => $item['product_id'],
                    'qty_cases' => $qtyCases,
                    'unit_price' => $component !== null ? (string) $component->bottler_unit_price : null,
                    'service_charge_per_case' => $component !== null ? (string) $component->service_charge_per_case : null,
                ]);
            }

            $this->sod->assertAndRecord($user, SodActions::PO_PREPARE, "po:{$po->id}", $po);

            return $po->load('lines');
        });
    }

    private function defaultBottlerSupplierId(): int
    {
        $id = DB::table('suppliers')->where('type', 'bottler')->orderBy('id')->value('id')
            ?? DB::table('suppliers')->orderBy('id')->value('id');

        if (! is_numeric($id)) {
            throw new DomainException('No supplier is configured. Seed East Africa Bottling S.C. before creating a PO.');
        }

        return (int) $id;
    }

    private function settingInt(string $key, int $branchId, int $fallback): int
    {
        try {
            $val = $this->settings->get($key, $branchId);
            if (is_numeric($val)) {
                return (int) $val;
            }
        } catch (InvalidArgumentException) {
            // Setting not registered; fall back to default
        }

        return $fallback;
    }

    private function normalizeDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date === null) {
            return CarbonImmutable::now('Africa/Addis_Ababa');
        }

        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date);
        }

        return CarbonImmutable::parse($date, 'Africa/Addis_Ababa');
    }
}
