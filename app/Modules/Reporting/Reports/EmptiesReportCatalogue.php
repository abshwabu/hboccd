<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Support\Rounding;
use Illuminate\Support\Facades\DB;

class EmptiesReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. Customer balances
        $registry->register(new QueryReportDefinition(
            key: 'empties.customer_balances',
            title: 'Customer Empties Balances',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('party_id', 'Customer ID', 'integer'),
                new ReportColumn('cases', 'Cases', 'integer'),
                new ReportColumn('value_etb', 'Deposit Value (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('empties_ledger')
                    ->where('party_type', 'customer')
                    ->groupBy('party_id')
                    ->selectRaw('party_id, SUM(qty_delta) as cases, SUM(value_delta) as value_etb');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'party_id' => (int) ($r->party_id ?? 0),
                    'cases' => (int) $r->cases,
                    'value_etb' => (string) Rounding::money((string) ($r->value_etb ?? '0')),
                ])->all();
            },
        ));

        // 2. Bottler balance
        $registry->register(new QueryReportDefinition(
            key: 'empties.bottler_balance',
            title: 'Bottler Empties Balance',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('party_id', 'Bottler ID', 'integer'),
                new ReportColumn('cases', 'Cases', 'integer'),
                new ReportColumn('value_etb', 'Deposit Value (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('empties_ledger')
                    ->where('party_type', 'bottler')
                    ->groupBy('party_id')
                    ->selectRaw('party_id, SUM(qty_delta) as cases, SUM(value_delta) as value_etb');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'party_id' => (int) ($r->party_id ?? 0),
                    'cases' => (int) $r->cases,
                    'value_etb' => (string) Rounding::money((string) ($r->value_etb ?? '0')),
                ])->all();
            },
        ));

        // 3. Weekly reconciliation history
        $registry->register(new QueryReportDefinition(
            key: 'empties.weekly_reconciliation_history',
            title: 'Weekly Empties Reconciliation History',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('id', 'Run ID', 'integer'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('created_at', 'Date', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('empties_reconciliation_runs')->orderByDesc('id')->limit(200);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'id' => (int) $r->id,
                    'status' => (string) ($r->status ?? ''),
                    'created_at' => (string) ($r->created_at ?? ''),
                ])->all();
            },
        ));

        // 4. Empties variance by van
        $registry->register(new QueryReportDefinition(
            key: 'empties.variance_by_van',
            title: 'Empties Variance by Van',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('party_id', 'Van / Trip ID', 'integer'),
                new ReportColumn('cases', 'Net Cases', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('empties_ledger')
                    ->where('party_type', 'van')
                    ->groupBy('party_id')
                    ->selectRaw('party_id, SUM(qty_delta) as cases');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'party_id' => (int) ($r->party_id ?? 0),
                    'cases' => (int) $r->cases,
                ])->all();
            },
        ));

        // 5. Damaged and rejected empties
        $registry->register(new QueryReportDefinition(
            key: 'empties.damaged_and_rejected',
            title: 'Damaged & Rejected Empties',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('condition', 'Condition'),
                new ReportColumn('cases', 'Cases', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('empties_ledger')
                    ->whereIn('condition', ['damaged', 'foreign', 'broken'])
                    ->groupBy('condition')
                    ->selectRaw('condition, SUM(qty_delta) as cases');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'condition' => (string) $r->condition,
                    'cases' => (int) $r->cases,
                ])->all();
            },
        ));
    }
}
