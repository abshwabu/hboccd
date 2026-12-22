<?php

namespace App\Filament\Pages;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Support\Rounding;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\DB;

class ErpDashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Haji Buno OCCD ERP';

    protected static string $view = 'filament.pages.erp-dashboard';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $branchName = $branchId !== null
            ? ((string) (DB::table('branches')->where('id', $branchId)->value('name') ?? 'Current Branch'))
            : 'All Branches';

        $productsCount = (int) DB::table('products')->where('status', 'active')->count();
        $customersCount = (int) DB::table('customers')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->count();
        $invoicesCount = (int) DB::table('sales_invoices')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->count();
        $stockUnits = (int) DB::table('stock_balances')
            ->where('status', 'available')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->sum('quantity_units');
        $expensesTotal = (string) Rounding::money((string) DB::table('operating_expenses')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->sum('amount'));
        $bankNet = (string) Rounding::money((string) DB::table('bank_statement_lines')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->sum('amount'));
        $vehiclesCount = (int) DB::table('vehicles')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->count();
        $pendingApprovals = (int) DB::table('approval_requests')
            ->where('status', 'pending')
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->count();

        $cards = [
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Cashier Counter (POS)',
                'stat' => number_format($productsCount).' products · '.number_format($invoicesCount).' invoices',
                'desc' => 'Look up products, stock levels, and record depot payments.',
                'url' => url('/admin/cashier-pos'),
                'badge' => 'Start Here',
                'icon' => 'heroicon-o-calculator',
                'tone' => 'crimson',
            ],
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Sales Orders & Invoices',
                'stat' => number_format($invoicesCount).' invoices',
                'desc' => 'Create orders, invoices (FS # optional for van sales), and gate passes.',
                'url' => url('/admin/sales-invoices'),
                'badge' => 'Sales',
                'icon' => 'heroicon-o-document-text',
                'tone' => 'crimson',
            ],
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Customers',
                'stat' => number_format($customersCount).' customers',
                'desc' => 'Register customers with TIN number, credit limits, and routes.',
                'url' => url('/admin/customers'),
                'badge' => 'Parties',
                'icon' => 'heroicon-o-user-group',
                'tone' => 'crimson',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Products & Prices',
                'stat' => number_format($productsCount).' active SKUs',
                'desc' => 'View Coca-Cola SKUs, pack sizes, prices, and returnables.',
                'url' => url('/admin/products'),
                'badge' => 'Catalog',
                'icon' => 'heroicon-o-cube',
                'tone' => 'amber',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Warehouse Stock (Loads)',
                'stat' => number_format($stockUnits).' base units',
                'desc' => 'Manage stock loads (Load Number), expiry dates, and blocks.',
                'url' => url('/admin/batches'),
                'badge' => 'Warehouse',
                'icon' => 'heroicon-o-archive-box',
                'tone' => 'amber',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Supplier Payments',
                'stat' => 'Attach receipt pictures',
                'desc' => 'Pay bottler invoices with bank ref and receipt picture upload.',
                'url' => url('/admin/supplier-payments'),
                'badge' => 'Purchasing',
                'icon' => 'heroicon-o-credit-card',
                'tone' => 'amber',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Bank Statement',
                'stat' => "Net ETB {$bankNet}",
                'desc' => 'Record credits/debits, filter by bank & date, export CSV.',
                'url' => url('/admin/bank-statements'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-building-library',
                'tone' => 'emerald',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Expenses',
                'stat' => "ETB {$expensesTotal}",
                'desc' => 'Record transport, loading & unloading, utilities, and receipts.',
                'url' => url('/admin/expenses'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-receipt-percent',
                'tone' => 'emerald',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Financial Statements',
                'stat' => 'Trial Balance · P&L · BS',
                'desc' => 'Live Trial Balance, Income Statement, and Balance Sheet.',
                'url' => url('/admin/financial-statements'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-scale',
                'tone' => 'emerald',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Van Daily Settlement',
                'stat' => '4-way sign-off',
                'desc' => 'Reconcile opening load, top-ups, breakage, returns, and cash.',
                'url' => url('/admin/van-settlement'),
                'badge' => 'Van',
                'icon' => 'heroicon-o-clipboard-document-check',
                'tone' => 'blue',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Fleet Operations',
                'stat' => number_format($vehiclesCount).' vehicles',
                'desc' => 'Vehicles, insurance expiry alerts, fuel logs, and work orders.',
                'url' => url('/admin/fleet-operations'),
                'badge' => 'Fleet',
                'icon' => 'heroicon-o-truck',
                'tone' => 'blue',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Owner Dashboard & Reports',
                'stat' => number_format($pendingApprovals).' pending approvals · 57 reports',
                'desc' => 'KPI scorecards, consolidated totals, Excel & PDF exports.',
                'url' => url('/admin/owner-dashboard'),
                'badge' => 'Reports',
                'icon' => 'heroicon-o-presentation-chart-line',
                'tone' => 'slate',
            ],
        ];

        $kpis = [
            [
                'label' => 'Available Stock',
                'value' => number_format($stockUnits),
                'unit' => 'base units',
                'meta_label' => 'Active Coca-Cola SKUs',
                'meta_value' => number_format($productsCount),
                'icon' => 'heroicon-o-archive-box',
                'tone' => 'crimson',
            ],
            [
                'label' => 'Sales Activity',
                'value' => number_format($invoicesCount),
                'unit' => 'invoices',
                'meta_label' => 'Registered Customers',
                'meta_value' => number_format($customersCount),
                'icon' => 'heroicon-o-document-text',
                'tone' => 'blue',
            ],
            [
                'label' => 'Net Bank Position',
                'value' => 'ETB '.$bankNet,
                'unit' => null,
                'meta_label' => 'Operating Expenses',
                'meta_value' => 'ETB '.$expensesTotal,
                'icon' => 'heroicon-o-building-library',
                'tone' => 'emerald',
            ],
            [
                'label' => 'Fleet & Governance',
                'value' => number_format($vehiclesCount),
                'unit' => 'vehicles',
                'meta_label' => 'Pending Approvals',
                'meta_value' => number_format($pendingApprovals),
                'icon' => 'heroicon-o-truck',
                'tone' => $pendingApprovals > 0 ? 'amber' : 'slate',
            ],
        ];

        return [
            'branchName' => $branchName,
            'todayLabel' => now()->format('l, M j, Y'),
            'kpis' => $kpis,
            'cards' => $cards,
        ];
    }
}
