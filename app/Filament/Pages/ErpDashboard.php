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
                'desc' => 'Look up Coca-Cola drinks, check available stock, and collect walk-in depot payments.',
                'when' => 'Use this first whenever a customer comes to the depot counter to buy drinks.',
                'keywords' => 'pos sell cashier counter payment walk-in buy drinks receipt cash',
                'url' => url('/admin/cashier-pos'),
                'badge' => 'Start Here',
                'icon' => 'heroicon-o-calculator',
                'tone' => 'crimson',
            ],
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Sales Orders & Invoices',
                'stat' => number_format($invoicesCount).' invoices',
                'desc' => 'Create customer orders, issue invoices (FS # optional for van sales), and print gate passes.',
                'when' => 'Use this for credit sales, large orders, or re-printing an invoice or gate pass.',
                'keywords' => 'invoice order sales gate pass fs number print credit bill',
                'url' => url('/admin/sales-invoices'),
                'badge' => 'Sales',
                'icon' => 'heroicon-o-document-text',
                'tone' => 'crimson',
            ],
            [
                'group' => 'Daily Sales & Customers',
                'title' => 'Customers',
                'stat' => number_format($customersCount).' customers',
                'desc' => 'Add new shops or hotels with their TIN number, phone, credit limit, and delivery route.',
                'when' => 'Use this before selling to a new shop or when updating a customer credit limit.',
                'keywords' => 'customer shop client hotel tin credit limit route register add new',
                'url' => url('/admin/customers'),
                'badge' => 'Parties',
                'icon' => 'heroicon-o-user-group',
                'tone' => 'crimson',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Products & Prices',
                'stat' => number_format($productsCount).' active SKUs',
                'desc' => 'Check Coca-Cola drink varieties, case sizes, selling prices, and returnable crate rules.',
                'when' => 'Use this to check today’s price per case or see which products require empty bottle deposits.',
                'keywords' => 'product price sku coca cola crate bottle rgb returnable catalog list',
                'url' => url('/admin/products'),
                'badge' => 'Catalog',
                'icon' => 'heroicon-o-cube',
                'tone' => 'amber',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Warehouse Stock (Loads)',
                'stat' => number_format($stockUnits).' base units',
                'desc' => 'View how much stock is in the warehouse by Load Number, check expiry dates, and hold damaged stock.',
                'when' => 'Use this to check what is in stock or which older load should go out first (FEFO).',
                'keywords' => 'stock warehouse load batch inventory expiry fefo quantity count store',
                'url' => url('/admin/batches'),
                'badge' => 'Warehouse',
                'icon' => 'heroicon-o-archive-box',
                'tone' => 'amber',
            ],
            [
                'group' => 'Warehouse & Purchasing',
                'title' => 'Supplier Payments',
                'stat' => 'Attach receipt pictures',
                'desc' => 'Record payments made to the Coca-Cola bottler with bank reference and receipt photo.',
                'when' => 'Use this right after paying the bottler at the bank so Finance can match the receipt.',
                'keywords' => 'supplier bottler payment pay coca cola bank slip receipt photo purchasing',
                'url' => url('/admin/supplier-payments'),
                'badge' => 'Purchasing',
                'icon' => 'heroicon-o-credit-card',
                'tone' => 'amber',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Bank Statement',
                'stat' => "Net ETB {$bankNet}",
                'desc' => 'Record bank deposits and withdrawals, filter by bank and date, and export to CSV.',
                'when' => 'Use this daily to log cash deposits, customer transfers, and check your bank balance.',
                'keywords' => 'bank statement deposit transfer money balance credit debit csv finance',
                'url' => url('/admin/bank-statements'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-building-library',
                'tone' => 'emerald',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Expenses',
                'stat' => "ETB {$expensesTotal}",
                'desc' => 'Log daily spending such as transport, loading/unloading labor, utilities, and attach receipts.',
                'when' => 'Use this whenever cash is spent on branch operations so daily cash stays balanced.',
                'keywords' => 'expense spending cost transport labor loading utilities petty cash receipt',
                'url' => url('/admin/expenses'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-receipt-percent',
                'tone' => 'emerald',
            ],
            [
                'group' => 'Finance & Money',
                'title' => 'Financial Statements',
                'stat' => 'Trial Balance · P&L · BS',
                'desc' => 'View live accounting summaries: Trial Balance, Profit & Loss (Income Statement), and Balance Sheet.',
                'when' => 'Use this for month-end accounting reviews, profit checks, and audits.',
                'keywords' => 'accounting trial balance profit loss p&l income balance sheet finance report',
                'url' => url('/admin/financial-statements'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-scale',
                'tone' => 'emerald',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Van Daily Settlement',
                'stat' => '4-way sign-off',
                'desc' => 'Close out each sales van at end of day: opening load, top-ups, breakage, empty returns, and cash.',
                'when' => 'Use this every evening when a sales van returns from its route.',
                'keywords' => 'van settlement driver salesman route cash breakage returns empties reconcile',
                'url' => url('/admin/van-settlement'),
                'badge' => 'Van',
                'icon' => 'heroicon-o-clipboard-document-check',
                'tone' => 'blue',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Fleet Operations',
                'stat' => number_format($vehiclesCount).' vehicles',
                'desc' => 'Manage trucks and vans, track insurance expiry dates, log fuel fill-ups, and schedule repairs.',
                'when' => 'Use this to record fuel, check vehicle maintenance, or review fleet cost per case.',
                'keywords' => 'fleet truck vehicle fuel diesel maintenance repair insurance driver',
                'url' => url('/admin/fleet-operations'),
                'badge' => 'Fleet',
                'icon' => 'heroicon-o-truck',
                'tone' => 'blue',
            ],
            [
                'group' => 'Fleet, HR & Reports',
                'title' => 'Owner Dashboard & Reports',
                'stat' => number_format($pendingApprovals).' pending approvals · 57 reports',
                'desc' => 'See total cash, stock value, overdue credit, empties exposure, KPI scorecards, and exports.',
                'when' => 'Use this for management meetings, branch comparisons, and Excel/PDF exports.',
                'keywords' => 'owner manager executive report kpi export excel pdf summary dashboard',
                'url' => url('/admin/owner-dashboard'),
                'badge' => 'Reports',
                'icon' => 'heroicon-o-presentation-chart-line',
                'tone' => 'slate',
            ],
        ];

        $workflows = [
            [
                'id' => 'depot-sale',
                'label' => 'Sell at Depot',
                'icon' => 'heroicon-o-shopping-bag',
                'summary' => 'Follow these 4 steps when a walk-in customer buys drinks at the depot counter.',
                'steps' => [
                    [
                        'title' => 'Check or Add Customer',
                        'desc' => 'Make sure the buyer is registered with phone/TIN if they need a receipt or credit.',
                        'url' => url('/admin/customers'),
                        'cta' => 'Open Customers',
                    ],
                    [
                        'title' => 'Ring Up Sale at POS',
                        'desc' => 'Pick the Coca-Cola items, confirm stock is available, and record payment.',
                        'url' => url('/admin/cashier-pos'),
                        'cta' => 'Open Cashier POS',
                    ],
                    [
                        'title' => 'Print Invoice & Gate Pass',
                        'desc' => 'Give the customer their invoice and gate pass so Security can clear the exit.',
                        'url' => url('/admin/sales-invoices'),
                        'cta' => 'View Invoices',
                    ],
                    [
                        'title' => 'Log Returned Empties',
                        'desc' => 'If the customer brought back glass bottles or crates, record them to credit their deposit.',
                        'url' => url('/admin/empties-receipts'),
                        'cta' => 'Record Empties',
                    ],
                ],
            ],
            [
                'id' => 'receive-stock',
                'label' => 'Receive Coca-Cola Stock',
                'icon' => 'heroicon-o-truck',
                'summary' => 'Follow these 4 steps when a supply truck arrives from the Coca-Cola bottler.',
                'steps' => [
                    [
                        'title' => 'Log Truck at Gate',
                        'desc' => 'Security records the truck plate, driver, seal number, and arrival time.',
                        'url' => url('/admin/gate-logs'),
                        'cta' => 'Open Gate Logs',
                    ],
                    [
                        'title' => 'Count & Receive (GRN)',
                        'desc' => 'Storekeeper counts full cases, notes any breakage, and posts the Goods Receipt.',
                        'url' => url('/admin/goods-receipts'),
                        'cta' => 'Open Goods Receipts',
                    ],
                    [
                        'title' => 'Verify Warehouse Loads',
                        'desc' => 'Confirm the new Load Number and expiry dates are now live in warehouse stock.',
                        'url' => url('/admin/batches'),
                        'cta' => 'Check Stock Loads',
                    ],
                    [
                        'title' => 'Pay Bottler & Upload Slip',
                        'desc' => 'Record the bank payment reference and attach a photo of the deposit slip.',
                        'url' => url('/admin/supplier-payments'),
                        'cta' => 'Record Payment',
                    ],
                ],
            ],
            [
                'id' => 'van-route',
                'label' => 'Van Route & Settlement',
                'icon' => 'heroicon-o-clipboard-document-check',
                'summary' => 'Follow these 4 steps from morning van loading to evening cash and crate sign-off.',
                'steps' => [
                    [
                        'title' => 'Load & Dispatch Van',
                        'desc' => 'Prepare the morning dispatch sheet listing all cases loaded onto the sales van.',
                        'url' => url('/admin/dispatch-sheets'),
                        'cta' => 'Open Dispatch Sheets',
                    ],
                    [
                        'title' => 'Record Route Invoices',
                        'desc' => 'Review or enter customer sales made on the route (FS # is optional for van sales).',
                        'url' => url('/admin/sales-invoices'),
                        'cta' => 'Open Sales Invoices',
                    ],
                    [
                        'title' => 'Evening Van Settlement',
                        'desc' => 'Match opening load vs sold cases, unsold returns, empties, breakage, and cash handed in.',
                        'url' => url('/admin/van-settlement'),
                        'cta' => 'Start Settlement',
                    ],
                    [
                        'title' => 'Log Cash Bank Deposit',
                        'desc' => 'Once the collected cash is banked, record the credit line on the Bank Statement.',
                        'url' => url('/admin/bank-statements'),
                        'cta' => 'Open Bank Statement',
                    ],
                ],
            ],
            [
                'id' => 'day-close',
                'label' => 'End-of-Day Close',
                'icon' => 'heroicon-o-moon',
                'summary' => 'Follow these 4 steps every evening to keep branch cash, stock, and reports accurate.',
                'steps' => [
                    [
                        'title' => 'Enter Today’s Expenses',
                        'desc' => 'Record any cash spent on fuel, labor, loading, or utilities with receipts attached.',
                        'url' => url('/admin/expenses'),
                        'cta' => 'Open Expenses',
                    ],
                    [
                        'title' => 'Confirm Bank Entries',
                        'desc' => 'Check that all customer bank transfers and daily cash deposits are recorded.',
                        'url' => url('/admin/bank-statements'),
                        'cta' => 'Check Bank Statement',
                    ],
                    [
                        'title' => 'Complete Day Closing',
                        'desc' => 'Lock today’s branch totals so figures cannot be accidentally changed later.',
                        'url' => url('/admin/day-closings'),
                        'cta' => 'Open Day Closings',
                    ],
                    [
                        'title' => 'Review Owner Summary',
                        'desc' => 'Check cash position, sales performance, overdue credit, and KPI scorecards.',
                        'url' => url('/admin/owner-dashboard'),
                        'cta' => 'Open Owner Dashboard',
                    ],
                ],
            ],
        ];

        $glossary = [
            [
                'term' => 'Branch Switcher (Top Right)',
                'def' => 'Shows which branch you are working in. Managers can switch branches or choose "Consolidated" to view all branches together in read-only mode.',
            ],
            [
                'term' => 'Load Number (Batch) & FEFO',
                'def' => 'Every delivery from Coca-Cola gets a Load Number with its expiry date. FEFO means "First Expired, First Out" — always sell older loads first.',
            ],
            [
                'term' => 'GRN (Goods Receipt Note)',
                'def' => 'The official warehouse count recorded when a bottler truck unloads. Posting a GRN adds the received cases into your live stock.',
            ],
            [
                'term' => 'Empties / RGB (Returnables)',
                'def' => 'Returnable Glass Bottles and plastic crates. The system tracks how many empty cases customers hold and how many you owe the bottler.',
            ],
            [
                'term' => 'Van 4-Way Settlement',
                'def' => 'End-of-day check where Warehouse, Empties Clerk, Cashier, and Salesman confirm: Loaded Cases = Sold + Returned + Breakage, and Cash matches sales.',
            ],
            [
                'term' => 'FS # (Fiscal Sales Number)',
                'def' => 'The fiscal receipt number from the cash register machine. Required for standard counter receipts and optional for van route invoices.',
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
            'isConsolidated' => $branchId === null,
            'todayLabel' => now()->format('l, M j, Y'),
            'pendingApprovals' => $pendingApprovals,
            'kpis' => $kpis,
            'cards' => $cards,
            'workflows' => $workflows,
            'glossary' => $glossary,
        ];
    }
}
