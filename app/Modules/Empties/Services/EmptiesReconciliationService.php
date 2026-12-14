<?php

namespace App\Modules\Empties\Services;

use App\Models\User;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Empties\Contracts\EmptiesReconciliationServiceContract;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Models\EmptiesReconciliationRun;
use App\Modules\Warehouse\Contracts\InvestigationServiceContract;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EmptiesReconciliationService implements EmptiesReconciliationServiceContract
{
    public function __construct(
        private readonly SettingsContract $settings,
        private readonly InvestigationServiceContract $investigations,
    ) {}

    public function runForBranch(
        int $branchId,
        CarbonInterface|string $periodStart,
        CarbonInterface|string $periodEnd,
        ?User $actor = null,
    ): EmptiesReconciliationRun {
        $start = $this->parseDate($periodStart)->startOfDay();
        $end = $this->parseDate($periodEnd)->endOfDay();
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $thresholdRaw = $this->settings->get('empties_variance_pct', $branchId);
        $thresholdPct = is_numeric($thresholdRaw)
            ? BigDecimal::of((string) $thresholdRaw)->toScale(4, RoundingMode::HalfUp)
            : BigDecimal::of('1.0000');

        return DB::transaction(function () use ($branchId, $start, $end, $now, $thresholdPct, $actor): EmptiesReconciliationRun {
            $returnableItems = DB::table('returnable_items')
                ->orderBy('id')
                ->get(['id', 'code', 'name', 'type']);

            $linksByProduct = DB::table('returnable_links')
                ->get(['product_id', 'returnable_item_id', 'qty_per_case'])
                ->groupBy('product_id');

            $productsUnitsPerCase = DB::table('products')
                ->pluck('units_per_case', 'id')
                ->map(static fn (mixed $v): int => max(1, (int) $v))
                ->all();

            // 1. Bought: full goods cases from posted GRNs in [start, end] * returnables per case
            $boughtByItem = [];
            $grnLines = DB::table('goods_receipt_lines as gl')
                ->join('goods_receipts as g', 'g.id', '=', 'gl.goods_receipt_id')
                ->where('g.branch_id', $branchId)
                ->where('g.status', 'posted')
                ->whereBetween('g.received_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                ->get(['gl.product_id', 'gl.accepted_qty']);

            foreach ($grnLines as $gl) {
                $pId = (int) $gl->product_id;
                $links = $linksByProduct->get($pId);
                if ($links === null || $links->isEmpty()) {
                    continue;
                }

                $upc = $productsUnitsPerCase[$pId] ?? 24;
                $cases = intdiv((int) $gl->accepted_qty, $upc);
                if ($cases <= 0) {
                    continue;
                }

                foreach ($links as $link) {
                    $itemId = (int) $link->returnable_item_id;
                    $boughtByItem[$itemId] = ($boughtByItem[$itemId] ?? 0) + ($cases * (int) $link->qty_per_case);
                }
            }

            // 2. Full-goods returnables on hand at opening (< start) and closing (<= end) from stock_ledger
            $fullGoodsOpeningByItem = $this->fullGoodsReturnablesAt($branchId, $start->subSecond(), $linksByProduct, $productsUnitsPerCase);
            $fullGoodsClosingByItem = $this->fullGoodsReturnablesAt($branchId, $end, $linksByProduct, $productsUnitsPerCase);

            $openingTotal = 0;
            $boughtTotal = 0;
            $deliveredTotal = 0;
            $collectedTotal = 0;
            $returnedBottlerTotal = 0;
            $expectedClosingTotal = 0;
            $closingTotal = 0;
            $breakdown = [];

            foreach ($returnableItems as $item) {
                $itemId = (int) $item->id;

                $emptiesOpening = (int) DB::table('empties_ledger')
                    ->where('branch_id', $branchId)
                    ->where('party_type', EmptiesLedgerEntry::PARTY_WAREHOUSE)
                    ->where('returnable_item_id', $itemId)
                    ->where('posted_at', '<', $start->toDateTimeString())
                    ->sum('qty_delta');

                $opening = $emptiesOpening + ($fullGoodsOpeningByItem[$itemId] ?? 0);
                $bought = $boughtByItem[$itemId] ?? 0;

                // Delivered to customers: positive customer ledger movements (excluding cash settlements)
                $delivered = (int) DB::table('empties_ledger')
                    ->where('branch_id', $branchId)
                    ->where('party_type', EmptiesLedgerEntry::PARTY_CUSTOMER)
                    ->where('returnable_item_id', $itemId)
                    ->where('qty_delta', '>', 0)
                    ->where('document_type', '!=', 'empties_cash_settlement')
                    ->whereBetween('posted_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                    ->sum('qty_delta');

                // Collected from customers and vans: positive warehouse empties_ledger movements (excluding adjustments & bottler)
                $collected = (int) DB::table('empties_ledger')
                    ->where('branch_id', $branchId)
                    ->where('party_type', EmptiesLedgerEntry::PARTY_WAREHOUSE)
                    ->where('returnable_item_id', $itemId)
                    ->where('qty_delta', '>', 0)
                    ->whereNotIn('document_type', ['empties_count_adjustment', 'adjustment_request', 'goods_receipt'])
                    ->whereBetween('posted_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                    ->sum('qty_delta');

                // Returned to bottler: negative warehouse movements for empties receipts / bottler returns
                $returnedToBottler = abs((int) DB::table('empties_ledger')
                    ->where('branch_id', $branchId)
                    ->where('party_type', EmptiesLedgerEntry::PARTY_WAREHOUSE)
                    ->where('returnable_item_id', $itemId)
                    ->where('qty_delta', '<', 0)
                    ->whereNotIn('document_type', ['empties_count_adjustment', 'adjustment_request'])
                    ->whereBetween('posted_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                    ->sum('qty_delta'));

                $emptiesClosing = (int) DB::table('empties_ledger')
                    ->where('branch_id', $branchId)
                    ->where('party_type', EmptiesLedgerEntry::PARTY_WAREHOUSE)
                    ->where('returnable_item_id', $itemId)
                    ->where('posted_at', '<=', $end->toDateTimeString())
                    ->sum('qty_delta');

                $closing = $emptiesClosing + ($fullGoodsClosingByItem[$itemId] ?? 0);
                $expectedClosing = $opening + $bought - $delivered + $collected - $returnedToBottler;
                $variance = $closing - $expectedClosing;

                $openingTotal += $opening;
                $boughtTotal += $bought;
                $deliveredTotal += $delivered;
                $collectedTotal += $collected;
                $returnedBottlerTotal += $returnedToBottler;
                $expectedClosingTotal += $expectedClosing;
                $closingTotal += $closing;

                $breakdown[] = [
                    'returnable_item_id' => $itemId,
                    'code' => (string) $item->code,
                    'name' => (string) $item->name,
                    'type' => (string) $item->type,
                    'opening_balance' => $opening,
                    'bought_qty' => $bought,
                    'delivered_to_customers_qty' => $delivered,
                    'collected_from_customers_and_vans_qty' => $collected,
                    'returned_to_bottler_qty' => $returnedToBottler,
                    'expected_closing_balance' => $expectedClosing,
                    'closing_balance' => $closing,
                    'variance_qty' => $variance,
                ];
            }

            $varianceTotal = $closingTotal - $expectedClosingTotal;
            $denominator = max(1, abs($openingTotal) + $boughtTotal + $collectedTotal + abs($expectedClosingTotal));

            if ($varianceTotal === 0) {
                $variancePct = BigDecimal::of('0.0000');
            } else {
                $variancePct = BigDecimal::of((string) abs($varianceTotal))
                    ->multipliedBy(100)
                    ->dividedBy($denominator, 4, RoundingMode::HalfUp);
            }

            $exceeded = $variancePct->isGreaterThan($thresholdPct);

            $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
            $seq = EmptiesReconciliationRun::withoutGlobalScopes()->where('branch_id', $branchId)->count() + 1;
            $runNo = sprintf('EMP-REC-%s-%s-%04d', $branchCode, $end->format('Y'), $seq);

            /** @var EmptiesReconciliationRun $run */
            $run = EmptiesReconciliationRun::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'run_no' => $runNo,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'opening_balance' => $openingTotal,
                'bought_qty' => $boughtTotal,
                'delivered_to_customers_qty' => $deliveredTotal,
                'collected_from_customers_and_vans_qty' => $collectedTotal,
                'returned_to_bottler_qty' => $returnedBottlerTotal,
                'expected_closing_balance' => $expectedClosingTotal,
                'closing_balance' => $closingTotal,
                'variance_qty' => $varianceTotal,
                'variance_pct' => (string) $variancePct,
                'threshold_pct' => (string) $thresholdPct,
                'exceeded_threshold' => $exceeded,
                'investigation_id' => null,
                'breakdown' => $breakdown,
                'run_by' => $actor?->id,
                'ran_at' => $now,
            ]);

            if ($exceeded) {
                $investigation = $this->investigations->open(
                    branchId: $branchId,
                    sourceType: $run->getMorphClass(),
                    sourceId: $run->id,
                    ownerId: null,
                    ownerRole: 'Operations Manager',
                    dueHours: 24,
                    title: "Empties reconciliation variance ({$runNo})",
                    body: "Weekly empties reconciliation {$runNo} recorded a variance of {$variancePct}% (threshold: {$thresholdPct}%, variance qty: {$varianceTotal}).",
                );

                $run->forceFill(['investigation_id' => $investigation->id])->save();
            }

            return $run->refresh();
        });
    }

    public function runWeeklyForAllBranches(?CarbonInterface $asOf = null): array
    {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)->setTimezone('Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $periodEnd = $now->subDay()->toDateString();
        $periodStart = $now->subDays(7)->toDateString();

        $branchIds = DB::table('branches')
            ->where('is_active', true)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $runs = [];
        foreach ($branchIds as $branchId) {
            $runs[] = $this->runForBranch($branchId, $periodStart, $periodEnd);
        }

        return $runs;
    }

    /**
     * @param  Collection<int|string, Collection<int, \stdClass>>  $linksByProduct
     * @param  array<int, int>  $productsUnitsPerCase
     * @return array<int, int>
     */
    private function fullGoodsReturnablesAt(
        int $branchId,
        CarbonImmutable $at,
        Collection $linksByProduct,
        array $productsUnitsPerCase,
    ): array {
        $result = [];

        $rows = DB::table('stock_ledger')
            ->where('branch_id', $branchId)
            ->where('posted_at', '<=', $at->toDateTimeString())
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(qty_delta_units) as total_units')
            ->get();

        foreach ($rows as $row) {
            $pId = (int) $row->product_id;
            $links = $linksByProduct->get($pId);
            if ($links === null || $links->isEmpty()) {
                continue;
            }

            $units = (int) $row->total_units;
            if ($units <= 0) {
                continue;
            }

            $upc = $productsUnitsPerCase[$pId] ?? 24;
            $cases = intdiv($units, $upc);
            if ($cases <= 0) {
                continue;
            }

            foreach ($links as $link) {
                $itemId = (int) $link->returnable_item_id;
                $result[$itemId] = ($result[$itemId] ?? 0) + ($cases * (int) $link->qty_per_case);
            }
        }

        return $result;
    }

    private function parseDate(CarbonInterface|string $date): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->setTimezone('Africa/Addis_Ababa');
        }

        return CarbonImmutable::parse($date, 'Africa/Addis_Ababa');
    }
}
