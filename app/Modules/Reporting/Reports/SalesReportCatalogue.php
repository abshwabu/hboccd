<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class SalesReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. Sales by SKU (with view_cost-protected cost & margin)
        $registry->register(new QueryReportDefinition(
            key: 'sales.by_sku',
            title: 'Sales by SKU',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('code', 'SKU'),
                new ReportColumn('name', 'Product'),
                new ReportColumn('qty', 'Qty', 'integer'),
                new ReportColumn('revenue', 'Revenue (ETB)', 'money'),
                new ReportColumn('cost', 'COGS (ETB)', 'money', requiresCostPermission: true),
                new ReportColumn('margin', 'Margin (ETB)', 'money', requiresCostPermission: true),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('sales_invoice_lines')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
                    ->join('products', 'products.id', '=', 'sales_invoice_lines.product_id')
                    ->leftJoin('inventory_costs', function ($join): void {
                        $join->on('inventory_costs.branch_id', '=', 'sales_invoices.branch_id')
                            ->on('inventory_costs.product_id', '=', 'sales_invoice_lines.product_id');
                    })
                    ->where('sales_invoices.status', 'posted')
                    ->where('sales_invoice_lines.line_type', 'goods')
                    ->groupBy('products.code', 'products.name', 'inventory_costs.weighted_avg_unit_cost')
                    ->selectRaw('products.code, products.name, SUM(sales_invoice_lines.qty) as qty, SUM(sales_invoice_lines.amount) as revenue, COALESCE(inventory_costs.weighted_avg_unit_cost, 0) as unit_cost');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('sales_invoices.branch_id', $f->branchId);
                }

                return $q->get()->map(static function (object $r): array {
                    $rev = Rounding::money((string) ($r->revenue ?? '0'));
                    $cost = Rounding::money(BigDecimal::of((string) $r->qty)->multipliedBy(BigDecimal::of((string) $r->unit_cost)));
                    $margin = Rounding::money($rev->minus($cost));

                    return [
                        'code' => (string) $r->code,
                        'name' => (string) $r->name,
                        'qty' => (int) $r->qty,
                        'revenue' => (string) $rev,
                        'cost' => (string) $cost,
                        'margin' => (string) $margin,
                    ];
                })->all();
            },
        ));

        // 2. Sales by customer
        $registry->register(new QueryReportDefinition(
            key: 'sales.by_customer',
            title: 'Sales by Customer',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('customer', 'Customer'),
                new ReportColumn('invoices', 'Invoices', 'integer'),
                new ReportColumn('total_etb', 'Total (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('sales_invoices')
                    ->leftJoin('customers', 'customers.id', '=', 'sales_invoices.customer_id')
                    ->where('sales_invoices.status', 'posted')
                    ->groupBy('customers.name', 'sales_invoices.walk_in_name')
                    ->selectRaw('COALESCE(customers.name, sales_invoices.walk_in_name, "Walk-in") as customer, COUNT(*) as invoices, SUM(sales_invoices.net_due) as total_etb');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('sales_invoices.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'customer' => (string) $r->customer,
                    'invoices' => (int) $r->invoices,
                    'total_etb' => (string) Rounding::money((string) ($r->total_etb ?? '0')),
                ])->all();
            },
        ));

        // 3. Sales by route
        $registry->register(new QueryReportDefinition(
            key: 'sales.by_route',
            title: 'Sales by Route',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('route', 'Route'),
                new ReportColumn('trips', 'Trips', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('trips')
                    ->leftJoin('routes', 'routes.id', '=', 'trips.route_id')
                    ->groupBy('routes.name')
                    ->selectRaw('COALESCE(routes.name, "Unassigned") as route, COUNT(*) as trips');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('trips.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'route' => (string) $r->route,
                    'trips' => (int) $r->trips,
                ])->all();
            },
        ));

        // 4. Sales by salesman
        $registry->register(new QueryReportDefinition(
            key: 'sales.by_salesman',
            title: 'Sales by Salesman',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('salesman', 'Salesman'),
                new ReportColumn('trips', 'Trips', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('trips')
                    ->leftJoin('users', 'users.id', '=', 'trips.salesman_id')
                    ->groupBy('users.name')
                    ->selectRaw('COALESCE(users.name, "Unknown") as salesman, COUNT(*) as trips');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('trips.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'salesman' => (string) $r->salesman,
                    'trips' => (int) $r->trips,
                ])->all();
            },
        ));

        // 5. Sales by channel
        $registry->register(new QueryReportDefinition(
            key: 'sales.by_channel',
            title: 'Sales by Channel',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('channel', 'Channel'),
                new ReportColumn('invoices', 'Invoices', 'integer'),
                new ReportColumn('total_etb', 'Total (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('sales_invoices')
                    ->where('status', 'posted')
                    ->groupBy('channel')
                    ->selectRaw('channel, COUNT(*) as invoices, SUM(net_due) as total_etb');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'channel' => (string) $r->channel,
                    'invoices' => (int) $r->invoices,
                    'total_etb' => (string) Rounding::money((string) ($r->total_etb ?? '0')),
                ])->all();
            },
        ));

        // 6. Depot daily closing summary
        $registry->register(new QueryReportDefinition(
            key: 'sales.depot_daily_closing',
            title: 'Depot Daily Closing Summary',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('closing_date', 'Date', 'date'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('cash_variance', 'Cash Variance (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('day_closings')->orderByDesc('closing_date')->limit(200);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'closing_date' => (string) $r->closing_date,
                    'status' => (string) $r->status,
                    'cash_variance' => (string) Rounding::money((string) ($r->cash_variance ?? '0')),
                ])->all();
            },
        ));

        // 7. Van settlement summary & variance league
        $registry->register(new QueryReportDefinition(
            key: 'sales.van_settlement_summary',
            title: 'Van Settlement Summary & Variance League',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('trip_no', 'Trip No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('distance_km', 'Distance (km)', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('trips')->orderByDesc('trip_date')->limit(200);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'trip_no' => (string) $r->trip_no,
                    'status' => (string) $r->status,
                    'distance_km' => (int) ($r->distance_km ?? 0),
                ])->all();
            },
        ));

        // 8. Price tier usage
        $registry->register(new QueryReportDefinition(
            key: 'sales.price_tier_usage',
            title: 'Price Tier Usage',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('tier_code', 'Tier'),
                new ReportColumn('customers', 'Customers', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('customers')
                    ->leftJoin('price_lists', 'price_lists.id', '=', 'customers.price_tier_id')
                    ->groupBy('price_lists.name')
                    ->selectRaw('COALESCE(price_lists.name, "Standard") as tier_code, COUNT(*) as customers');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('customers.branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'tier_code' => (string) $r->tier_code,
                    'customers' => (int) $r->customers,
                ])->all();
            },
        ));

        // 9. Promotion performance
        $registry->register(new QueryReportDefinition(
            key: 'sales.promotion_performance',
            title: 'Promotion Performance',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('name', 'Promotion'),
                new ReportColumn('type', 'Type'),
                new ReportColumn('status', 'Status'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('promotions')->orderByDesc('id');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'name' => (string) $r->name,
                    'type' => (string) $r->type,
                    'status' => (string) $r->status,
                ])->all();
            },
        ));

        // 10. Paid-but-uncollected orders
        $registry->register(new QueryReportDefinition(
            key: 'sales.paid_uncollected_orders',
            title: 'Paid-but-Uncollected Orders',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('order_no', 'Order No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('created_at', 'Created At', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('sales_orders')->whereIn('status', ['paid', 'picking', 'ready']);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'order_no' => (string) $r->order_no,
                    'status' => (string) $r->status,
                    'created_at' => (string) ($r->created_at ?? ''),
                ])->all();
            },
        ));

        // 11. Voids and reversals
        $registry->register(new QueryReportDefinition(
            key: 'sales.voids_and_reversals',
            title: 'Sales Voids & Reversals',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('invoice_no', 'Invoice No'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('net_due', 'Net Due (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('sales_invoices')->whereIn('status', ['reversed', 'voided']);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'invoice_no' => (string) $r->invoice_no,
                    'status' => (string) $r->status,
                    'net_due' => (string) Rounding::money((string) ($r->net_due ?? '0')),
                ])->all();
            },
        ));
    }
}
