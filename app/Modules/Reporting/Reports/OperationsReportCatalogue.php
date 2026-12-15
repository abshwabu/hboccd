<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Support\Rounding;
use Illuminate\Support\Facades\DB;

class OperationsReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. Stock on hand
        $registry->register(new QueryReportDefinition(
            key: 'ops.stock_on_hand',
            title: 'Stock on Hand',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'SKU'),
                new ReportColumn('name', 'Product'),
                new ReportColumn('quantity_units', 'Units', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('stock_balances')
                    ->join('products', 'products.id', '=', 'stock_balances.product_id')
                    ->where('stock_balances.status', 'available')
                    ->groupBy('products.code', 'products.name')
                    ->selectRaw('products.code, products.name, SUM(stock_balances.quantity_units) as quantity_units');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('stock_balances.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'name' => (string) $r->name,
                    'quantity_units' => (int) $r->quantity_units,
                ])->all();
            },
        ));

        // 2. Stock by status
        $registry->register(new QueryReportDefinition(
            key: 'ops.stock_by_status',
            title: 'Stock by Status',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('status', 'Status'),
                new ReportColumn('quantity_units', 'Units', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('stock_balances')
                    ->groupBy('status')
                    ->selectRaw('status, SUM(quantity_units) as quantity_units');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'status' => (string) $r->status,
                    'quantity_units' => (int) $r->quantity_units,
                ])->all();
            },
        ));

        // 3. Stock ledger
        $registry->register(new QueryReportDefinition(
            key: 'ops.stock_ledger',
            title: 'Stock Ledger',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('document_no', 'Document'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('quantity_delta', 'Delta (Units)', 'integer'),
                new ReportColumn('posted_at', 'Posted At', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('stock_ledger')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'document_no' => (string) $r->document_no,
                    'status' => (string) $r->status,
                    'quantity_delta' => (int) $r->quantity_delta,
                    'posted_at' => (string) ($r->posted_at ?? ''),
                ])->all();
            },
        ));

        // 4. Near-expiry
        $registry->register(new QueryReportDefinition(
            key: 'ops.near_expiry',
            title: 'Near-Expiry Stock',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'SKU'),
                new ReportColumn('batch_code', 'Batch'),
                new ReportColumn('expiry_date', 'Expiry Date', 'date'),
                new ReportColumn('quantity_units', 'Units', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $cutoff = now()->addDays(30)->toDateString();
                $q = DB::table('stock_balances')
                    ->join('products', 'products.id', '=', 'stock_balances.product_id')
                    ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
                    ->where('stock_balances.quantity_units', '>', 0)
                    ->where('batches.expiry_date', '<=', $cutoff)
                    ->select('products.code', 'batches.batch_code', 'batches.expiry_date', 'stock_balances.quantity_units');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('stock_balances.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'batch_code' => (string) $r->batch_code,
                    'expiry_date' => (string) $r->expiry_date,
                    'quantity_units' => (int) $r->quantity_units,
                ])->all();
            },
        ));

        // 5. Low and overstock
        $registry->register(new QueryReportDefinition(
            key: 'ops.low_and_overstock',
            title: 'Low & Overstock Report',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'SKU'),
                new ReportColumn('flag_type', 'Flag'),
                new ReportColumn('status', 'Status'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('replenishment_flags')
                    ->join('products', 'products.id', '=', 'replenishment_flags.product_id')
                    ->select('products.code', 'replenishment_flags.id');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('replenishment_flags.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'flag_type' => 'reorder',
                    'status' => 'flagged',
                ])->all();
            },
        ));

        // 6. FEFO compliance (overrides used)
        $registry->register(new QueryReportDefinition(
            key: 'ops.fefo_compliance',
            title: 'FEFO Compliance & Overrides',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('id', 'Override ID', 'integer'),
                new ReportColumn('reason', 'Reason'),
                new ReportColumn('created_at', 'Date', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('fefo_overrides')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'id' => (int) $r->id,
                    'reason' => (string) ($r->reason ?? ''),
                    'created_at' => (string) ($r->created_at ?? ''),
                ])->all();
            },
        ));

        // 7. Count accuracy
        $registry->register(new QueryReportDefinition(
            key: 'ops.count_accuracy',
            title: 'Inventory Count Accuracy',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('period', 'Period'),
                new ReportColumn('value', 'Accuracy (%)', 'decimal'),
                new ReportColumn('target', 'Target (%)', 'decimal'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('kpi_snapshots')->whereIn('metric', ['count_accuracy', 'count_accuracy_pct']);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'period' => (string) $r->period,
                    'value' => (string) Rounding::money((string) $r->value),
                    'target' => (string) Rounding::money((string) ($r->target ?? '99.00')),
                ])->all();
            },
        ));

        // 8. Variances by reason code
        $registry->register(new QueryReportDefinition(
            key: 'ops.variances_by_reason',
            title: 'Stock Variances by Reason Code',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('reason_code', 'Reason Code'),
                new ReportColumn('count', 'Adjustments', 'integer'),
                new ReportColumn('total_value', 'Value (ETB)', 'money', requiresCostPermission: true),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('adjustment_requests')
                    ->groupBy('reason')
                    ->selectRaw('reason as reason_code, COUNT(*) as cnt, COALESCE(SUM(total_value), 0) as total_value');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'reason_code' => (string) ($r->reason_code ?? 'UNSPECIFIED'),
                    'count' => (int) $r->cnt,
                    'total_value' => (string) Rounding::money((string) $r->total_value),
                ])->all();
            },
        ));

        // 9. Quarantine register
        $registry->register(new QueryReportDefinition(
            key: 'ops.quarantine_register',
            title: 'Quarantine Stock Register',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'SKU'),
                new ReportColumn('batch_code', 'Batch'),
                new ReportColumn('quantity_units', 'Units', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('stock_balances')
                    ->join('products', 'products.id', '=', 'stock_balances.product_id')
                    ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
                    ->where('stock_balances.status', 'quarantine')
                    ->where('stock_balances.quantity_units', '>', 0)
                    ->select('products.code', 'batches.batch_code', 'stock_balances.quantity_units');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('stock_balances.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'code' => (string) $r->code,
                    'batch_code' => (string) $r->batch_code,
                    'quantity_units' => (int) $r->quantity_units,
                ])->all();
            },
        ));

        // 10. Claims and credit notes aging
        $registry->register(new QueryReportDefinition(
            key: 'ops.claims_and_credit_notes_aging',
            title: 'Claims & Credit Notes Aging',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('claim_no', 'Claim No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('amount', 'Amount (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('claims')->orderByDesc('id');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'claim_no' => (string) $r->claim_no,
                    'status' => (string) $r->status,
                    'amount' => (string) Rounding::money((string) ($r->amount ?? '0')),
                ])->all();
            },
        ));

        // 11. GRN timeliness
        $registry->register(new QueryReportDefinition(
            key: 'ops.grn_timeliness',
            title: 'GRN Timeliness',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('grn_no', 'GRN No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('posted_at', 'Posted At', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('goods_receipts')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'grn_no' => (string) $r->grn_no,
                    'status' => (string) $r->status,
                    'posted_at' => (string) ($r->posted_at ?? ''),
                ])->all();
            },
        ));

        // 12. Breakage rate
        $registry->register(new QueryReportDefinition(
            key: 'ops.breakage_rate',
            title: 'Breakage Rate',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('period', 'Period'),
                new ReportColumn('value', 'Breakage (%)', 'decimal'),
                new ReportColumn('target', 'Target (%)', 'decimal'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('kpi_snapshots')->whereIn('metric', ['breakage_rate', 'breakage_rate_pct']);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'period' => (string) $r->period,
                    'value' => (string) Rounding::money((string) $r->value),
                    'target' => (string) Rounding::money((string) ($r->target ?? '0.50')),
                ])->all();
            },
        ));

        // 13. Adjustments by value
        $registry->register(new QueryReportDefinition(
            key: 'ops.adjustments_by_value',
            title: 'Stock Adjustments by Value',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('adjustment_no', 'Adjustment No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('total_value', 'Value (ETB)', 'money', requiresCostPermission: true),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('adjustment_requests')->orderByDesc('id')->limit(500);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'adjustment_no' => (string) $r->request_no,
                    'status' => (string) $r->status,
                    'total_value' => (string) Rounding::money((string) ($r->total_value ?? '0')),
                ])->all();
            },
        ));
    }
}
