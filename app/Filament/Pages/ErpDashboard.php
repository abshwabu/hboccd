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
                'stat' => "{$productsCount} products · {$invoicesCount} invoices",
                'desc' => 'Look up products, stock levels, and record depot payments.',
                'url' => url('/admin/cashier-pos'),
                'badge' => 'Start Here',
            ],
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Sales Orders & Invoices',
                'stat' => "{$invoicesCount} invoices",
                'desc' => 'Create orders, invoices (FS # optional for van sales), and gate passes.',
                'url' => url('/admin/sales-invoices'),
                'badge' => 'Sales',
            ],
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Customers',
                'stat' => "{$customersCount} customers",
                'desc' => 'Register customers with TIN number, credit limits, and routes.',
                'url' => url('/admin/customers'),
                'badge' => 'Parties',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Products & Prices',
                'stat' => "{$productsCount} active SKUs",
                'desc' => 'View Coca-Cola SKUs, pack sizes, prices, and returnables.',
                'url' => url('/admin/products'),
                'badge' => 'Catalog',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Warehouse Stock (Loads)',
                'stat' => number_format($stockUnits).' base units',
                'desc' => 'Manage stock loads (Load Number), expiry dates, and blocks.',
                'url' => url('/admin/batches'),
                'badge' => 'Warehouse',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Supplier Payments',
                'stat' => 'Attach receipt pictures',
                'desc' => 'Pay bottler invoices with bank ref and receipt picture upload.',
                'url' => url('/admin/supplier-payments'),
                'badge' => 'Purchasing',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Bank Statement',
                'stat' => "Net ETB {$bankNet}",
                'desc' => 'Record credits/debits, filter by bank & date, export CSV.',
                'url' => url('/admin/bank-statements'),
                'badge' => 'Finance',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Expenses',
                'stat' => "ETB {$expensesTotal}",
                'desc' => 'Record transport, loading & unloading, utilities, and receipts.',
                'url' => url('/admin/expenses'),
                'badge' => 'Finance',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Financial Statements',
                'stat' => 'Trial Balance · P&L · BS',
                'desc' => 'Live Trial Balance, Income Statement, and Balance Sheet.',
                'url' => url('/admin/financial-statements'),
                'badge' => 'Finance',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Van Daily Settlement',
                'stat' => '4-way sign-off',
                'desc' => 'Reconcile opening load, top-ups, breakage, returns, and cash.',
                'url' => url('/admin/van-settlement'),
                'badge' => 'Van',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Fleet Operations',
                'stat' => "{$vehiclesCount} vehicles",
                'desc' => 'Vehicles, insurance expiry alerts, fuel logs, and work orders.',
                'url' => url('/admin/fleet-operations'),
                'badge' => 'Fleet',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Owner Dashboard & Reports',
                'stat' => "{$pendingApprovals} pending approvals · 57 reports",
                'desc' => 'KPI scorecards, consolidated totals, Excel & PDF exports.',
                'url' => url('/admin/owner-dashboard'),
                'badge' => 'Reports',
            ],
        ];

        return [
            'branchName' => $branchName,
            'cards' => $cards,
        ];
    }
}
