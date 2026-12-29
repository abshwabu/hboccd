<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Models\Account;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Automatically posts operational Sales and Purchasing documents into the General Ledger
 * via the idempotent AutoPostingService, both in real time (event listeners) and on-demand backfill.
 */
class OperationalAutoPostingSyncService
{
    public function __construct(
        private readonly AutoPostingServiceContract $autoPost,
    ) {}

    public function isLedgerReady(): bool
    {
        return Account::query()
            ->whereIn('code', ['1010', '1021', '1100', '1200', '2010', '2020', '2300', '4010', '6040'])
            ->where('is_active', true)
            ->count() >= 7;
    }

    /**
     * Backfill all posted sales invoices, supplier invoices, and paid supplier payments
     * that do not yet have a corresponding GL journal.
     *
     * @return array{sales: int, supplier_invoices: int, supplier_payments: int}
     */
    public function syncAll(?int $branchId = null): array
    {
        if (! $this->isLedgerReady()) {
            return ['sales' => 0, 'supplier_invoices' => 0, 'supplier_payments' => 0];
        }

        $salesPosted = 0;
        $supplierInvoicesPosted = 0;
        $supplierPaymentsPosted = 0;

        $existingSalesIds = DB::table('journals')
            ->where('source_type', 'sales_invoice')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('source_id')
            ->all();

        $salesIds = DB::table('sales_invoices')
            ->where('status', 'posted')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($existingSalesIds !== [], static fn ($q) => $q->whereNotIn('id', $existingSalesIds))
            ->pluck('id');

        foreach ($salesIds as $id) {
            if ($this->syncSalesInvoice((int) $id)) {
                $salesPosted++;
            }
        }

        $existingSupplierInvIds = DB::table('journals')
            ->where('source_type', 'supplier_invoice')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('source_id')
            ->all();

        $supplierInvIds = DB::table('supplier_invoices')
            ->where('total_g', '>', 0)
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($existingSupplierInvIds !== [], static fn ($q) => $q->whereNotIn('id', $existingSupplierInvIds))
            ->pluck('id');

        foreach ($supplierInvIds as $id) {
            if ($this->syncSupplierInvoice((int) $id)) {
                $supplierInvoicesPosted++;
            }
        }

        $existingSupplierPayIds = DB::table('journals')
            ->where('source_type', 'supplier_payment')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('source_id')
            ->all();

        $supplierPayIds = DB::table('supplier_payments')
            ->where('status', 'paid')
            ->where('amount_paid', '>', 0)
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($existingSupplierPayIds !== [], static fn ($q) => $q->whereNotIn('id', $existingSupplierPayIds))
            ->pluck('id');

        foreach ($supplierPayIds as $id) {
            if ($this->syncSupplierPayment((int) $id)) {
                $supplierPaymentsPosted++;
            }
        }

        $existingPayrollIds = DB::table('journals')
            ->where('source_type', 'payroll_run')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->pluck('source_id')
            ->all();

        $payrollIds = DB::table('payroll_runs')
            ->where('status', 'posted')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($existingPayrollIds !== [], static fn ($q) => $q->whereNotIn('id', $existingPayrollIds))
            ->pluck('id');

        foreach ($payrollIds as $id) {
            $this->syncPayrollRun((int) $id);
        }

        return [
            'sales' => $salesPosted,
            'supplier_invoices' => $supplierInvoicesPosted,
            'supplier_payments' => $supplierPaymentsPosted,
        ];
    }

    public function syncSalesInvoice(int $invoiceId): bool
    {
        if (! $this->isLedgerReady()) {
            return false;
        }

        $inv = DB::table('sales_invoices')->where('id', $invoiceId)->first();
        if ($inv === null || $inv->status !== 'posted') {
            return false;
        }

        $goodsPreVat = Rounding::money((string) ($inv->goods_pre_vat ?? '0.00'));
        $vatTotal = Rounding::money((string) ($inv->vat_total ?? '0.00'));
        $depositTotal = Rounding::money((string) ($inv->deposit_total ?? '0.00'));
        $emptiesCredit = Rounding::money((string) ($inv->empties_credit_total ?? '0.00'));
        $netDue = Rounding::money((string) ($inv->net_due ?? '0.00'));

        // Reconcile any rounding difference so Debits === Credits
        $creditSide = $goodsPreVat->plus($vatTotal)->plus($depositTotal);
        if ($creditSide->compareTo(BigDecimal::zero()) <= 0) {
            if ($netDue->compareTo(BigDecimal::zero()) <= 0) {
                return false;
            }
            $goodsPreVat = $netDue;
            $vatTotal = BigDecimal::of('0.00');
            $depositTotal = BigDecimal::of('0.00');
            $emptiesCredit = BigDecimal::of('0.00');
            $creditSide = $netDue;
        }

        $debitSide = $netDue->plus($emptiesCredit);
        if ($debitSide->compareTo($creditSide) !== 0) {
            $netDue = Rounding::money($creditSide->minus($emptiesCredit));
            if ($netDue->isNegative()) {
                $netDue = BigDecimal::of('0.00');
                $emptiesCredit = $creditSide;
            }
        }

        $settlementCode = $this->resolveSalesSettlementAccountCode((int) $inv->id);
        $date = $inv->posted_at !== null
            ? CarbonImmutable::parse((string) $inv->posted_at)->toDateString()
            : CarbonImmutable::parse((string) ($inv->created_at ?? now()))->toDateString();

        try {
            $this->autoPost->postSalesInvoice(
                branchId: (int) $inv->branch_id,
                invoiceId: (int) $inv->id,
                date: $date,
                settlementAccountCode: $settlementCode,
                goodsPreVat: (string) $goodsPreVat,
                vatTotal: (string) $vatTotal,
                depositTotal: (string) $depositTotal,
                emptiesCreditTotal: (string) $emptiesCredit,
                netDue: (string) $netDue,
                customerId: $inv->customer_id !== null ? (int) $inv->customer_id : null,
                memo: "Sales Invoice {$inv->invoice_no}",
            );

            $cogs = $this->estimateInvoiceCogs((int) $inv->branch_id, (int) $inv->id, $date);
            if ($cogs->isPositive()) {
                $this->autoPost->postSaleReleased(
                    branchId: (int) $inv->branch_id,
                    releaseId: (int) $inv->id,
                    date: $date,
                    cogsTotal: (string) $cogs,
                    memo: "COGS for Sales Invoice {$inv->invoice_no}",
                );
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function syncSupplierInvoice(int $supplierInvoiceId): bool
    {
        if (! $this->isLedgerReady()) {
            return false;
        }

        $inv = DB::table('supplier_invoices')->where('id', $supplierInvoiceId)->first();
        if ($inv === null) {
            return false;
        }

        $totalE = Rounding::money((string) ($inv->total_e ?? '0.00'));
        $totalF = Rounding::money((string) ($inv->total_f ?? '0.00'));
        $totalG = Rounding::money((string) ($inv->total_g ?? '0.00'));

        if (! $totalG->isPositive()) {
            return false;
        }

        if ($totalE->plus($totalF)->compareTo($totalG) !== 0) {
            $totalE = Rounding::money($totalG->minus($totalF));
            if ($totalE->isNegative()) {
                $totalE = $totalG;
                $totalF = BigDecimal::of('0.00');
            }
        }

        $date = $inv->invoice_date !== null
            ? CarbonImmutable::parse((string) $inv->invoice_date)->toDateString()
            : now()->toDateString();

        try {
            if ($totalE->isPositive()) {
                $this->autoPost->postGoodsReceipt(
                    branchId: (int) $inv->branch_id,
                    grnId: (int) $inv->id,
                    date: $date,
                    landedCostExVat: (string) $totalE,
                    memo: "Inventory Receipt for {$inv->invoice_no}",
                );
            }

            $this->autoPost->postSupplierInvoice(
                branchId: (int) $inv->branch_id,
                invoiceId: (int) $inv->id,
                date: $date,
                eExVat: (string) $totalE,
                fInputVat: (string) $totalF,
                gTotal: (string) $totalG,
                memo: "Supplier Invoice {$inv->invoice_no} ({$inv->supplier_invoice_no})",
            );

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function syncSupplierPayment(int $supplierPaymentId): bool
    {
        if (! $this->isLedgerReady()) {
            return false;
        }

        $pay = DB::table('supplier_payments')->where('id', $supplierPaymentId)->first();
        if ($pay === null || $pay->status !== 'paid') {
            return false;
        }

        $amountPaid = Rounding::money((string) ($pay->amount_paid ?? '0.00'));
        $withholding = Rounding::money((string) ($pay->withholding_amount ?? '0.00'));
        $gross = Rounding::money($amountPaid->plus($withholding));

        if (! $gross->isPositive()) {
            return false;
        }

        $date = $pay->paid_at !== null
            ? CarbonImmutable::parse((string) $pay->paid_at)->toDateString()
            : CarbonImmutable::parse((string) ($pay->created_at ?? now()))->toDateString();

        $accountCode = $pay->method === 'cash' ? '1010' : '1021';

        try {
            $this->autoPost->postSupplierPayment(
                branchId: (int) $pay->branch_id,
                paymentId: (int) $pay->id,
                date: $date,
                gGross: (string) $gross,
                payableBank: (string) $amountPaid,
                hWithholding: (string) $withholding,
                bankAccountCode: $accountCode,
                memo: "Supplier Payment {$pay->payment_no}",
            );

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function syncPayrollRun(int $payrollRunId): bool
    {
        if (! $this->isLedgerReady()) {
            return false;
        }

        $run = DB::table('payroll_runs')->where('id', $payrollRunId)->first();
        if ($run === null || $run->status !== 'posted') {
            return false;
        }

        $totals = is_string($run->totals) ? json_decode($run->totals, true) : (is_array($run->totals) ? $run->totals : []);
        if (! is_array($totals)) {
            $totals = [];
        }

        $gross = Rounding::money((string) ($totals['gross'] ?? '0.00'));
        $employerPension = Rounding::money((string) ($totals['pension_employer'] ?? '0.00'));
        $net = Rounding::money((string) ($totals['net'] ?? '0.00'));

        $grossExpense = Rounding::money($gross->plus($employerPension));
        if (! $grossExpense->isPositive()) {
            return false;
        }

        if ($net->isGreaterThan($grossExpense)) {
            $net = $grossExpense;
        }
        $liabilities = Rounding::money($grossExpense->minus($net));

        $date = $run->pay_date !== null
            ? CarbonImmutable::parse((string) $run->pay_date)->toDateString()
            : now()->toDateString();

        try {
            $this->autoPost->postPayroll(
                branchId: (int) $run->branch_id,
                payrollRunId: (int) $run->id,
                date: $date,
                grossExpense: (string) $grossExpense,
                netPayable: (string) $net,
                liabilities: (string) $liabilities,
                memo: "Payroll Run {$run->run_no} ({$run->period})",
            );

            // Also record Net Salary disbursement in Bank Statement if branch has an active bank account
            if ($net->isPositive()) {
                $bankAccountId = DB::table('bank_accounts')
                    ->where('branch_id', $run->branch_id)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->value('id');

                if ($bankAccountId !== null) {
                    $exists = DB::table('bank_statement_lines')
                        ->where('branch_id', $run->branch_id)
                        ->where('bank_account_id', (int) $bankAccountId)
                        ->where('reference', (string) $run->run_no)
                        ->exists();

                    if (! $exists) {
                        $now = CarbonImmutable::now('Africa/Addis_Ababa');
                        DB::table('bank_statement_lines')->insert([
                            'branch_id' => (int) $run->branch_id,
                            'bank_account_id' => (int) $bankAccountId,
                            'sender_name' => 'Staff Payroll Disbursement',
                            'statement_date' => $date,
                            'reference' => (string) $run->run_no,
                            'description' => "Monthly Payroll {$run->period} ({$run->run_no})",
                            'amount' => (string) $net->negated(),
                            'credit' => '0.00',
                            'debit' => (string) $net,
                            'status' => 'matched',
                            'matched_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function resolveSalesSettlementAccountCode(int $invoiceId): string
    {
        $method = DB::table('payments')
            ->where('invoice_id', $invoiceId)
            ->orderByDesc('id')
            ->value('method');

        return match ((string) $method) {
            'cash' => '1010',
            'bank', 'cheque' => '1021',
            'prepaid' => '2210',
            default => '1100',
        };
    }

    private function estimateInvoiceCogs(int $branchId, int $invoiceId, string $date): BigDecimal
    {
        $lines = DB::table('sales_invoice_lines')
            ->join('products', 'products.id', '=', 'sales_invoice_lines.product_id')
            ->where('sales_invoice_lines.sales_invoice_id', $invoiceId)
            ->where('sales_invoice_lines.line_type', 'product')
            ->where('sales_invoice_lines.qty', '>', 0)
            ->get([
                'sales_invoice_lines.product_id',
                'sales_invoice_lines.qty',
                'products.units_per_case',
            ]);

        if ($lines->isEmpty()) {
            return BigDecimal::of('0.00');
        }

        $total = BigDecimal::of('0.00');
        foreach ($lines as $line) {
            $productId = (int) $line->product_id;
            $qtyCases = (int) $line->qty;
            $unitsPerCase = max(1, (int) ($line->units_per_case ?? 1));

            $avgUnitCost = DB::table('inventory_costs')
                ->where('branch_id', $branchId)
                ->where('product_id', $productId)
                ->value('weighted_avg_unit_cost');

            if ($avgUnitCost !== null && BigDecimal::of((string) $avgUnitCost)->isPositive()) {
                $lineCost = BigDecimal::of((string) $avgUnitCost)->multipliedBy($qtyCases * $unitsPerCase);
                $total = $total->plus(Rounding::money($lineCost));

                continue;
            }

            $comp = DB::table('price_components')
                ->where('product_id', $productId)
                ->whereDate('effective_from', '<=', $date)
                ->where(static function ($sub) use ($date): void {
                    $sub->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $date);
                })
                ->orderByRaw('CASE WHEN approved_by IS NOT NULL THEN 0 ELSE 1 END')
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first(['bottler_unit_price', 'service_charge_per_case']);

            if ($comp !== null) {
                $caseCost = BigDecimal::of((string) ($comp->bottler_unit_price ?? '0'))
                    ->plus(BigDecimal::of((string) ($comp->service_charge_per_case ?? '0')));
                $lineCost = $caseCost->multipliedBy($qtyCases)->toScale(2, RoundingMode::HalfUp);
                $total = $total->plus($lineCost);
            }
        }

        return Rounding::money($total);
    }
}
