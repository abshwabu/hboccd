<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class FinanceReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. Supplier statement
        $registry->register(new QueryReportDefinition(
            key: 'finance.supplier_statement',
            title: 'Supplier Statement',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('entry_type', 'Type'),
                new ReportColumn('amount', 'Amount (ETB)', 'money'),
                new ReportColumn('created_at', 'Date', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('supplier_ledger')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'entry_type' => (string) ($r->entry_type ?? ''),
                    'amount' => (string) Rounding::money((string) ($r->amount ?? '0')),
                    'created_at' => (string) ($r->created_at ?? ''),
                ])->all();
            },
        ));

        // 2. Payables aging
        $registry->register(new QueryReportDefinition(
            key: 'finance.payables_aging',
            title: 'Supplier Payables Aging',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('invoice_no', 'Invoice No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('payable_amount', 'Payable (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('supplier_invoices')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'invoice_no' => (string) ($r->invoice_no ?? ''),
                    'status' => (string) $r->status,
                    'payable_amount' => (string) Rounding::money((string) ($r->payable_amount ?? '0')),
                ])->all();
            },
        ));

        // 3. VAT report
        $registry->register(new QueryReportDefinition(
            key: 'finance.vat',
            title: 'VAT Summary (Output & Input)',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('side', 'Side'),
                new ReportColumn('vat_etb', 'VAT (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $outQ = DB::table('sales_invoices')->where('status', 'posted');
                $inQ = DB::table('supplier_invoices')->where('status', 'posted');
                if (! $f->consolidated && $f->branchId !== null) {
                    $outQ->where('branch_id', $f->branchId);
                    $inQ->where('branch_id', $f->branchId);
                }

                return [
                    ['side' => 'Output VAT (Sales)', 'vat_etb' => (string) Rounding::money((string) $outQ->sum('vat_total'))],
                    ['side' => 'Input VAT (Purchases)', 'vat_etb' => (string) Rounding::money((string) $inQ->sum('vat_amount'))],
                ];
            },
        ));

        // 4. Withholding tax report
        $registry->register(new QueryReportDefinition(
            key: 'finance.withholding',
            title: 'Withholding Tax Register (3%)',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('invoice_no', 'Supplier Invoice'),
                new ReportColumn('wht_amount', 'WHT (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('supplier_invoices')->where('status', 'posted')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'invoice_no' => (string) ($r->invoice_no ?? ''),
                    'wht_amount' => (string) Rounding::money((string) ($r->wht_amount ?? '0')),
                ])->all();
            },
        ));

        // 5. Excise cost report
        $registry->register(new QueryReportDefinition(
            key: 'finance.excise_cost',
            title: 'Excise Cost Summary',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('invoice_no', 'Supplier Invoice'),
                new ReportColumn('excise_total', 'Excise (ETB)', 'money', requiresCostPermission: true),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('supplier_invoices')->where('status', 'posted')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'invoice_no' => (string) ($r->invoice_no ?? ''),
                    'excise_total' => (string) Rounding::money(
                        BigDecimal::of((string) ($r->excise_soft_drinks ?? '0'))
                            ->plus(BigDecimal::of((string) ($r->excise_water ?? '0'))),
                    ),
                ])->all();
            },
        ));

        // 6. Cashbook
        $registry->register(new QueryReportDefinition(
            key: 'finance.cashbook',
            title: 'Cashbook Register',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('date', 'Date', 'date'),
                new ReportColumn('debit', 'Debit (ETB)', 'money'),
                new ReportColumn('credit', 'Credit (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('journal_lines')
                    ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                    ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                    ->where('journals.status', 'posted')
                    ->where('accounts.code', '1010')
                    ->select('journals.date', 'journal_lines.debit', 'journal_lines.credit')
                    ->orderByDesc('journals.date')
                    ->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('journals.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'date' => (string) $r->date,
                    'debit' => (string) Rounding::money((string) $r->debit),
                    'credit' => (string) Rounding::money((string) $r->credit),
                ])->all();
            },
        ));

        // 7. Bank reconciliation
        $registry->register(new QueryReportDefinition(
            key: 'finance.bank_reconciliation',
            title: 'Bank Reconciliation Status',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('reference', 'Reference'),
                new ReportColumn('amount', 'Amount (ETB)', 'money'),
                new ReportColumn('status', 'Match Status'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('bank_statement_lines')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'reference' => (string) ($r->reference ?? ''),
                    'amount' => (string) Rounding::money((string) ($r->amount ?? '0')),
                    'status' => (string) ($r->match_status ?? 'unmatched'),
                ])->all();
            },
        ));

        // 8. Trial balance
        $registry->register(new QueryReportDefinition(
            key: 'finance.trial_balance',
            title: 'Trial Balance',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'Account Code'),
                new ReportColumn('name', 'Account Name'),
                new ReportColumn('debit', 'Debit (ETB)', 'money'),
                new ReportColumn('credit', 'Credit (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('journal_lines')
                    ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                    ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                    ->where('journals.status', 'posted')
                    ->groupBy('accounts.code', 'accounts.name')
                    ->orderBy('accounts.code')
                    ->selectRaw('accounts.code, accounts.name, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('journals.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'name' => (string) $r->name,
                    'debit' => (string) Rounding::money((string) $r->debit),
                    'credit' => (string) Rounding::money((string) $r->credit),
                ])->all();
            },
        ));

        // 9. Income statement
        $registry->register(new QueryReportDefinition(
            key: 'finance.income_statement',
            title: 'Income Statement (P&L)',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('type', 'Type'),
                new ReportColumn('name', 'Account'),
                new ReportColumn('amount', 'Net (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('journal_lines')
                    ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                    ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                    ->where('journals.status', 'posted')
                    ->whereIn('accounts.type', ['revenue', 'expense'])
                    ->groupBy('accounts.type', 'accounts.name')
                    ->selectRaw('accounts.type, accounts.name, SUM(journal_lines.credit - journal_lines.debit) as net');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('journals.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'type' => (string) $r->type,
                    'name' => (string) $r->name,
                    'amount' => (string) Rounding::money((string) $r->net),
                ])->all();
            },
        ));

        // 10. Balance sheet
        $registry->register(new QueryReportDefinition(
            key: 'finance.balance_sheet',
            title: 'Balance Sheet',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('type', 'Type'),
                new ReportColumn('name', 'Account'),
                new ReportColumn('balance', 'Balance (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('journal_lines')
                    ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
                    ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                    ->where('journals.status', 'posted')
                    ->whereIn('accounts.type', ['asset', 'liability', 'equity'])
                    ->groupBy('accounts.type', 'accounts.name')
                    ->selectRaw('accounts.type, accounts.name, SUM(journal_lines.debit - journal_lines.credit) as bal');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('journals.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'type' => (string) $r->type,
                    'name' => (string) $r->name,
                    'balance' => (string) Rounding::money((string) $r->bal),
                ])->all();
            },
        ));

        // 11. Stock and empties valuation
        $registry->register(new QueryReportDefinition(
            key: 'finance.stock_and_empties_valuation',
            title: 'Stock & Empties Valuation',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('category', 'Asset Category'),
                new ReportColumn('value_etb', 'Value (ETB)', 'money', requiresCostPermission: true),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $stockQ = DB::table('inventory_costs');
                $empQ = DB::table('empties_ledger');
                if (! $f->consolidated && $f->branchId !== null) {
                    $stockQ->where('branch_id', $f->branchId);
                    $empQ->where('branch_id', $f->branchId);
                }

                return [
                    ['category' => 'Full Goods Inventory', 'value_etb' => (string) Rounding::money((string) $stockQ->sum('total_cost_etb'))],
                    ['category' => 'Empties Deposit Exposure', 'value_etb' => (string) Rounding::money((string) $empQ->sum('value_delta'))],
                ];
            },
        ));

        // 12. Expenses by category
        $registry->register(new QueryReportDefinition(
            key: 'finance.expenses_by_category',
            title: 'Operating Expenses by Category',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('category', 'Category'),
                new ReportColumn('total_etb', 'Total (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('operating_expenses')
                    ->groupBy('category')
                    ->selectRaw('category, SUM(amount) as total_etb');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'category' => (string) $r->category,
                    'total_etb' => (string) Rounding::money((string) ($r->total_etb ?? '0')),
                ])->all();
            },
        ));
    }
}
