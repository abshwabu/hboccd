<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OwnerDashboardService implements OwnerDashboardContract
{
    /** @var array<string, array{label: string, target: string, higher_is_better: bool, unit: string}> */
    public const array KPI_DEFAULTS = [
        'count_accuracy' => ['label' => 'Count Accuracy', 'target' => '99.0000', 'higher_is_better' => true, 'unit' => '%'],
        'breakage_rate' => ['label' => 'Breakage Rate', 'target' => '0.5000', 'higher_is_better' => false, 'unit' => '%'],
        'fefo_compliance' => ['label' => 'FEFO Compliance', 'target' => '100.0000', 'higher_is_better' => true, 'unit' => '%'],
        'grn_timeliness' => ['label' => 'GRN Timeliness', 'target' => '95.0000', 'higher_is_better' => true, 'unit' => '%'],
        'empties_variance' => ['label' => 'Empties Variance', 'target' => '1.0000', 'higher_is_better' => false, 'unit' => '%'],
    ];

    public function summary(?int $branchId, string $dateFrom, string $dateTo): array
    {
        $from = CarbonImmutable::parse($dateFrom);
        $to = CarbonImmutable::parse($dateTo);
        $spanDays = max(1, (int) $from->diffInDays($to) + 1);
        $prevTo = $from->subDay();
        $prevFrom = $prevTo->subDays($spanDays - 1);

        $period = $to->format('Y-m');

        return [
            'branch_id' => $branchId,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'previous_from' => $prevFrom->toDateString(),
            'previous_to' => $prevTo->toDateString(),
            'sales_by_branch_and_channel' => $this->salesByBranchAndChannel($branchId, $from->toDateString(), $to->toDateString(), $prevFrom->toDateString(), $prevTo->toDateString()),
            'cash_position' => $this->cashPosition($branchId, $to->toDateString()),
            'stock_value_etb' => $this->stockValue($branchId),
            'receivables' => $this->receivables($branchId, $to->toDateString()),
            'empties_exposure' => $this->emptiesExposure($branchId),
            'open_claims' => $this->openClaims($branchId),
            'pending_approvals_and_exceptions' => $this->pendingApprovalsAndExceptions($branchId),
            'kpi_tiles' => $this->kpiTiles($branchId, $period),
        ];
    }

    public function recordKpiSnapshot(
        int $branchId,
        string $period,
        string $metricKey,
        string $actualValue,
        string $targetValue,
        bool $higherIsBetter = true,
        string $unit = '%',
    ): void {
        $actual = BigDecimal::of($actualValue);
        $target = BigDecimal::of($targetValue);

        DB::table('kpi_snapshots')->updateOrInsert(
            [
                'branch_id' => $branchId,
                'metric' => $metricKey,
                'period' => $period,
            ],
            [
                'value' => (string) $actual,
                'target' => (string) $target,
                'metadata' => json_encode(['unit' => $unit, 'higher_is_better' => $higherIsBetter], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @return list<array{branch_code: string, channel: string, current_etb: string, previous_etb: string, delta_etb: string}>
     */
    private function salesByBranchAndChannel(?int $branchId, string $from, string $to, string $prevFrom, string $prevTo): array
    {
        $fetch = function (string $start, string $end) use ($branchId): array {
            $q = DB::table('sales_invoices')
                ->join('branches', 'branches.id', '=', 'sales_invoices.branch_id')
                ->where('sales_invoices.status', 'posted')
                ->whereBetween('sales_invoices.posted_at', [$start.' 00:00:00', $end.' 23:59:59'])
                ->groupBy('branches.code', 'sales_invoices.channel')
                ->selectRaw('branches.code as branch_code, sales_invoices.channel, SUM(sales_invoices.net_due) as total_etb');

            if ($branchId !== null) {
                $q->where('sales_invoices.branch_id', $branchId);
            }

            $map = [];
            foreach ($q->get() as $row) {
                $k = $row->branch_code.'|'.$row->channel;
                $map[$k] = Rounding::money((string) ($row->total_etb ?? '0'));
            }

            return $map;
        };

        $current = $fetch($from, $to);
        $previous = $fetch($prevFrom, $prevTo);

        $keys = array_values(array_unique(array_merge(array_keys($current), array_keys($previous))));
        sort($keys);

        $out = [];
        foreach ($keys as $key) {
            [$branchCode, $channel] = explode('|', $key, 2);
            $cur = $current[$key] ?? BigDecimal::of('0.00');
            $prev = $previous[$key] ?? BigDecimal::of('0.00');
            $delta = Rounding::money($cur->minus($prev));

            $out[] = [
                'branch_code' => $branchCode,
                'channel' => $channel,
                'current_etb' => (string) $cur,
                'previous_etb' => (string) $prev,
                'delta_etb' => (string) $delta,
            ];
        }

        return $out;
    }

    /**
     * @return array{cash_etb: string, bank_etb: string, total_etb: string}
     */
    private function cashPosition(?int $branchId, string $asOf): array
    {
        $q = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journals.status', 'posted')
            ->where('journals.date', '<=', $asOf)
            ->where(static function ($sub): void {
                $sub->where('accounts.code', '1010')
                    ->orWhere('accounts.code', 'like', '1010-%')
                    ->orWhere('accounts.code', '1020')
                    ->orWhere('accounts.code', '1021')
                    ->orWhere('accounts.code', 'like', '1020-%');
            });

        if ($branchId !== null) {
            $q->where('journals.branch_id', $branchId);
        }

        $rows = $q->groupBy('accounts.code')
            ->selectRaw('accounts.code, SUM(journal_lines.debit) as dr, SUM(journal_lines.credit) as cr')
            ->get();

        $cash = BigDecimal::of('0.00');
        $bank = BigDecimal::of('0.00');
        $hasCashGl = false;
        $hasBankGl = false;

        foreach ($rows as $row) {
            $code = (string) $row->code;
            $net = Rounding::money(BigDecimal::of((string) ($row->dr ?? '0'))->minus(BigDecimal::of((string) ($row->cr ?? '0'))));

            if ($code === '1010' || str_starts_with($code, '1010-')) {
                $hasCashGl = true;
                $cash = $cash->plus($net);
            } elseif ($code === '1020' || $code === '1021' || str_starts_with($code, '1020-')) {
                $hasBankGl = true;
                $bank = $bank->plus($net);
            }
        }

        $asOfEnd = $asOf.' 23:59:59';

        if (! $hasCashGl) {
            $cashIn = DB::table('payments')
                ->where('method', 'cash')
                ->where('status', 'confirmed')
                ->whereRaw('COALESCE(confirmed_at, created_at) <= ?', [$asOfEnd])
                ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                ->sum('amount');

            $cashOutSupplier = DB::table('supplier_payments')
                ->where('method', 'cash')
                ->where('status', 'paid')
                ->whereRaw('COALESCE(paid_at, created_at) <= ?', [$asOfEnd])
                ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                ->sum('amount_paid');

            $cashOutExpenses = DB::table('operating_expenses')
                ->whereIn('payment_method', ['cash', 'petty_cash'])
                ->whereIn('status', ['approved', 'posted'])
                ->where('created_at', '<=', $asOfEnd)
                ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                ->sum('amount');

            $cash = BigDecimal::of((string) ($cashIn ?: '0.00'))
                ->minus(BigDecimal::of((string) ($cashOutSupplier ?: '0.00')))
                ->minus(BigDecimal::of((string) ($cashOutExpenses ?: '0.00')));
        }

        if (! $hasBankGl) {
            $stmtLines = DB::table('bank_statement_lines')
                ->where('statement_date', '<=', $asOf)
                ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                ->get(['credit', 'debit', 'amount']);

            if ($stmtLines->isNotEmpty()) {
                foreach ($stmtLines as $line) {
                    $credit = BigDecimal::of((string) ($line->credit ?? '0.00'));
                    $debit = BigDecimal::of((string) ($line->debit ?? '0.00'));
                    if ($credit->compareTo(BigDecimal::zero()) === 0 && $debit->compareTo(BigDecimal::zero()) === 0) {
                        $bank = $bank->plus(BigDecimal::of((string) ($line->amount ?? '0.00')));
                    } else {
                        $bank = $bank->plus($credit->minus($debit));
                    }
                }
            } else {
                $bankIn = DB::table('payments')
                    ->whereIn('method', ['bank', 'cheque'])
                    ->where('status', 'confirmed')
                    ->whereRaw('COALESCE(confirmed_at, created_at) <= ?', [$asOfEnd])
                    ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                    ->sum('amount');

                $bankOutSupplier = DB::table('supplier_payments')
                    ->whereIn('method', ['bank', 'cheque'])
                    ->where('status', 'paid')
                    ->whereRaw('COALESCE(paid_at, created_at) <= ?', [$asOfEnd])
                    ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                    ->sum('amount_paid');

                $bankOutExpenses = DB::table('operating_expenses')
                    ->where('payment_method', 'bank')
                    ->whereIn('status', ['approved', 'posted'])
                    ->where('created_at', '<=', $asOfEnd)
                    ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                    ->sum('amount');

                $bank = BigDecimal::of((string) ($bankIn ?: '0.00'))
                    ->minus(BigDecimal::of((string) ($bankOutSupplier ?: '0.00')))
                    ->minus(BigDecimal::of((string) ($bankOutExpenses ?: '0.00')));
            }
        }

        return [
            'cash_etb' => (string) Rounding::money($cash),
            'bank_etb' => (string) Rounding::money($bank),
            'total_etb' => (string) Rounding::money($cash->plus($bank)),
        ];
    }

    private function stockValue(?int $branchId): string
    {
        $q = DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->leftJoin('inventory_costs', function ($join): void {
                $join->on('inventory_costs.branch_id', '=', 'stock_balances.branch_id')
                    ->on('inventory_costs.product_id', '=', 'stock_balances.product_id');
            })
            ->where('stock_balances.status', 'available')
            ->where('stock_balances.quantity_units', '>', 0)
            ->select(
                'stock_balances.product_id',
                'stock_balances.quantity_units',
                'products.units_per_case',
                'inventory_costs.weighted_avg_unit_cost',
            );

        if ($branchId !== null) {
            $q->where('stock_balances.branch_id', $branchId);
        }

        $rows = $q->get();
        if ($rows->isEmpty()) {
            return '0.00';
        }

        // Preload fallback bottler case prices for any products without an inventory_costs record yet
        $missingProductIds = [];
        foreach ($rows as $row) {
            $cost = BigDecimal::of((string) ($row->weighted_avg_unit_cost ?? '0.0000'));
            if ($cost->compareTo(BigDecimal::zero()) <= 0) {
                $missingProductIds[(int) $row->product_id] = true;
            }
        }

        $fallbackCasePriceByProduct = [];
        if ($missingProductIds !== []) {
            $today = now()->toDateString();
            $components = DB::table('price_components')
                ->whereIn('product_id', array_keys($missingProductIds))
                ->whereDate('effective_from', '<=', $today)
                ->where(static function ($sub) use ($today): void {
                    $sub->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $today);
                })
                ->orderByRaw('CASE WHEN approved_by IS NOT NULL THEN 0 ELSE 1 END')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->get(['product_id', 'bottler_unit_price', 'service_charge_per_case']);

            foreach ($components as $comp) {
                $pid = (int) $comp->product_id;
                if (! array_key_exists($pid, $fallbackCasePriceByProduct)) {
                    $fallbackCasePriceByProduct[$pid] = BigDecimal::of((string) ($comp->bottler_unit_price ?? '0'))
                        ->plus(BigDecimal::of((string) ($comp->service_charge_per_case ?? '0')));
                }
            }
        }

        $total = BigDecimal::of('0.00');
        foreach ($rows as $row) {
            $units = BigDecimal::of((string) $row->quantity_units);
            $unitCost = BigDecimal::of((string) ($row->weighted_avg_unit_cost ?? '0.0000'));

            if ($unitCost->compareTo(BigDecimal::zero()) <= 0) {
                $pid = (int) $row->product_id;
                if (isset($fallbackCasePriceByProduct[$pid])) {
                    $unitsPerCase = max(1, (int) ($row->units_per_case ?? 1));
                    $unitCost = $fallbackCasePriceByProduct[$pid]->dividedBy($unitsPerCase, 4, RoundingMode::HalfUp);
                }
            }

            $total = $total->plus(Rounding::money($units->multipliedBy($unitCost)));
        }

        return (string) Rounding::money($total);
    }

    /**
     * @return array{total_etb: string, overdue_etb: string}
     */
    private function receivables(?int $branchId, string $asOf): array
    {
        $q = DB::table('sales_invoices')
            ->where('status', 'posted')
            ->select('id', 'net_due', 'due_date');

        if ($branchId !== null) {
            $q->where('branch_id', $branchId);
        }

        $invoices = $q->get();
        if ($invoices->isEmpty()) {
            return ['total_etb' => '0.00', 'overdue_etb' => '0.00'];
        }

        $ids = $invoices->pluck('id')->all();
        $paidMap = DB::table('payment_allocations')
            ->whereIn('invoice_id', $ids)
            ->groupBy('invoice_id')
            ->selectRaw('invoice_id, SUM(amount) as paid')
            ->pluck('paid', 'invoice_id')
            ->all();

        $total = BigDecimal::of('0.00');
        $overdue = BigDecimal::of('0.00');

        foreach ($invoices as $inv) {
            $payable = BigDecimal::of((string) $inv->net_due);
            $paid = BigDecimal::of((string) ($paidMap[$inv->id] ?? '0.00'));
            $balance = $payable->minus($paid);

            if ($balance->compareTo(BigDecimal::zero()) > 0) {
                $total = $total->plus($balance);
                if ($inv->due_date !== null && (string) $inv->due_date < $asOf) {
                    $overdue = $overdue->plus($balance);
                }
            }
        }

        return [
            'total_etb' => (string) Rounding::money($total),
            'overdue_etb' => (string) Rounding::money($overdue),
        ];
    }

    /**
     * @return array{customer_cases: int, customer_etb: string, bottler_cases: int, bottler_etb: string}
     */
    private function emptiesExposure(?int $branchId): array
    {
        $q = DB::table('empties_ledger')
            ->select('party_type', 'qty_delta', 'value_delta');

        if ($branchId !== null) {
            $q->where('branch_id', $branchId);
        }

        $custCases = 0;
        $custEtb = BigDecimal::of('0.00');
        $botCases = 0;
        $botEtb = BigDecimal::of('0.00');

        foreach ($q->get() as $row) {
            if ($row->party_type === 'customer') {
                $custCases += (int) $row->qty_delta;
                $custEtb = $custEtb->plus(BigDecimal::of((string) ($row->value_delta ?? '0.00')));
            } elseif ($row->party_type === 'bottler') {
                $botCases += (int) $row->qty_delta;
                $botEtb = $botEtb->plus(BigDecimal::of((string) ($row->value_delta ?? '0.00')));
            }
        }

        return [
            'customer_cases' => $custCases,
            'customer_etb' => (string) Rounding::money($custEtb),
            'bottler_cases' => $botCases,
            'bottler_etb' => (string) Rounding::money($botEtb),
        ];
    }

    /**
     * @return array{count: int, total_etb: string}
     */
    private function openClaims(?int $branchId): array
    {
        $q = DB::table('claims')->whereIn('status', ['open', 'submitted']);
        if ($branchId !== null) {
            $q->where('branch_id', $branchId);
        }

        $row = $q->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total_etb')->first();

        return [
            'count' => (int) ($row->cnt ?? 0),
            'total_etb' => (string) Rounding::money((string) ($row->total_etb ?? '0.00')),
        ];
    }

    /**
     * @return array{pending_approvals: int, open_deviations: int}
     */
    private function pendingApprovalsAndExceptions(?int $branchId): array
    {
        $appQ = DB::table('approval_requests')->where('status', 'pending');
        $devQ = DB::table('deviation_logs')->where('status', 'pending');

        if ($branchId !== null) {
            $appQ->where('branch_id', $branchId);
            $devQ->where('branch_id', $branchId);
        }

        return [
            'pending_approvals' => $appQ->count(),
            'open_deviations' => $devQ->count(),
        ];
    }

    /**
     * @return list<array{metric_key: string, label: string, actual: string, target: string, unit: string, status: string}>
     */
    private function kpiTiles(?int $branchId, string $period): array
    {
        $q = DB::table('kpi_snapshots')->where('period', $period);
        if ($branchId !== null) {
            $q->where('branch_id', $branchId);
        }

        $rows = $q->get();
        $byMetric = [];
        foreach ($rows as $row) {
            $byMetric[(string) $row->metric][] = $row;
        }

        $tiles = [];
        foreach (self::KPI_DEFAULTS as $key => $meta) {
            $metricRows = $byMetric[$key] ?? [];
            if ($metricRows === []) {
                $tiles[] = [
                    'metric_key' => $key,
                    'label' => $meta['label'],
                    'actual' => '0.00',
                    'target' => (string) Rounding::money($meta['target']),
                    'unit' => $meta['unit'],
                    'status' => 'warning',
                ];

                continue;
            }

            $sumVal = BigDecimal::of('0.0000');
            foreach ($metricRows as $r) {
                $sumVal = $sumVal->plus(BigDecimal::of((string) $r->value));
            }
            $avgVal = $sumVal->dividedBy(count($metricRows), 4, RoundingMode::HalfUp);
            $targetVal = BigDecimal::of((string) ($metricRows[0]->target ?? $meta['target']));

            $onTarget = $meta['higher_is_better']
                ? $avgVal->compareTo($targetVal) >= 0
                : $avgVal->compareTo($targetVal) <= 0;

            $tiles[] = [
                'metric_key' => $key,
                'label' => $meta['label'],
                'actual' => (string) Rounding::money($avgVal),
                'target' => (string) Rounding::money($targetVal),
                'unit' => $meta['unit'],
                'status' => $onTarget ? 'on_target' : 'breach',
            ];
        }

        return $tiles;
    }
}
