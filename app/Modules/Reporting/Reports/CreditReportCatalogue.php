<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Support\Rounding;
use Illuminate\Support\Facades\DB;

class CreditReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. Aging
        $registry->register(new QueryReportDefinition(
            key: 'credit.aging',
            title: 'Receivables Aging',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('invoice_no', 'Invoice No'),
                new ReportColumn('due_date', 'Due Date', 'date'),
                new ReportColumn('net_due', 'Amount (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('sales_invoices')->where('status', 'posted')->whereNotNull('due_date');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'invoice_no' => (string) $r->invoice_no,
                    'due_date' => (string) $r->due_date,
                    'net_due' => (string) Rounding::money((string) $r->net_due),
                ])->all();
            },
        ));

        // 2. Blocked customers
        $registry->register(new QueryReportDefinition(
            key: 'credit.blocked_customers',
            title: 'Blocked Credit Customers',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'Code'),
                new ReportColumn('name', 'Customer'),
                new ReportColumn('credit_status', 'Credit Status'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('customers')->whereNotNull('credit_blocked_at');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'name' => (string) $r->name,
                    'credit_status' => 'blocked',
                ])->all();
            },
        ));

        // 3. Credit exposure vs limit
        $registry->register(new QueryReportDefinition(
            key: 'credit.exposure_vs_limit',
            title: 'Credit Exposure vs Limit',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('name', 'Customer'),
                new ReportColumn('credit_limit', 'Limit (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('customers')->where('credit_limit', '>', 0);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'name' => (string) $r->name,
                    'credit_limit' => (string) Rounding::money((string) $r->credit_limit),
                ])->all();
            },
        ));

        // 4. Collections
        $registry->register(new QueryReportDefinition(
            key: 'credit.collections',
            title: 'Collections Register',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('receipt_no', 'Receipt No'),
                new ReportColumn('method', 'Method'),
                new ReportColumn('amount', 'Amount (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('payments')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'receipt_no' => (string) ($r->receipt_no ?? ''),
                    'method' => (string) $r->method,
                    'amount' => (string) Rounding::money((string) $r->amount),
                ])->all();
            },
        ));

        // 5. Bounced cheques
        $registry->register(new QueryReportDefinition(
            key: 'credit.bounced_cheques',
            title: 'Bounced Cheques',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('cheque_no', 'Cheque No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('amount', 'Amount (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('cheques')->where('status', 'bounced');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'cheque_no' => (string) $r->cheque_no,
                    'status' => (string) $r->status,
                    'amount' => (string) Rounding::money((string) $r->amount),
                ])->all();
            },
        ));

        // 6. Customer statement summary
        $registry->register(new QueryReportDefinition(
            key: 'credit.customer_statement_summary',
            title: 'Customer Statement Summary',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'Code'),
                new ReportColumn('name', 'Customer'),
                new ReportColumn('credit_limit', 'Credit Limit (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('customers')->orderBy('name')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'name' => (string) $r->name,
                    'credit_limit' => (string) Rounding::money((string) ($r->credit_limit ?? '0')),
                ])->all();
            },
        ));
    }
}
