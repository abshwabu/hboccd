<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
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
        $user = auth()->user();
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $branchName = $branchId !== null
            ? ((string) (DB::table('branches')->where('id', $branchId)->value('name') ?? 'Current Branch'))
            : 'All Branches';

        $roles = $user instanceof User ? $this->resolveUserRoleNames($user, $branchId) : [];
        $primaryRole = $roles[0] ?? 'Team Member';
        $canAny = static function (array $permissions) use ($user, $branchId): bool {
            if (! $user instanceof User) {
                return false;
            }
            if ($permissions === []) {
                return true;
            }
            $access = app(AccessServiceContract::class);
            foreach ($permissions as $permission) {
                if ($access->can($user, $permission, $branchId)) {
                    return true;
                }
            }

            return false;
        };

        $metrics = $this->loadBranchMetrics($branchId);
        $hero = $this->resolveHeroProfile($primaryRole, $user instanceof User ? $user->name : 'User', $branchName);
        $heroActions = $this->resolveHeroActions($primaryRole, $canAny);
        $kpis = $this->resolveRoleKpis($primaryRole, $metrics, $canAny);
        $cards = $this->resolveRoleCards($metrics, $canAny);
        $workflows = $this->resolveRoleWorkflows($canAny);
        $glossary = $this->resolveRoleGlossary($canAny);

        $showApprovalsAlert = $canAny([
            'reporting.reports.view',
            'purchasing.purchase_orders.approve',
            'purchasing.bottler_invoices.approve',
            'finance.journals.approve',
            'credit.approvals.approve',
        ]);

        return [
            'branchName' => $branchName,
            'isConsolidated' => $branchId === null,
            'todayLabel' => now()->format('l, M j, Y'),
            'userRoles' => $roles,
            'primaryRole' => $primaryRole,
            'heroTitle' => $hero['title'],
            'heroSubtitle' => $hero['subtitle'],
            'heroActions' => $heroActions,
            'pendingApprovals' => $showApprovalsAlert ? $metrics['pendingApprovals'] : 0,
            'kpis' => $kpis,
            'cards' => $cards,
            'workflows' => $workflows,
            'glossary' => $glossary,
        ];
    }

    /**
     * @return list<string>
     */
    private function resolveUserRoleNames(User $user, ?int $branchId): array
    {
        $roleIds = DB::table('role_assignments')
            ->where('user_id', $user->id)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id');
                if ($branchId !== null) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->pluck('role_id')
            ->all();

        if ($roleIds === []) {
            return [];
        }

        /** @var list<string> $names */
        $names = DB::table('roles')
            ->whereIn('id', $roleIds)
            ->orderBy('id')
            ->pluck('name')
            ->map(static fn (mixed $n): string => (string) $n)
            ->values()
            ->all();

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadBranchMetrics(?int $branchId): array
    {
        return [
            'productsCount' => (int) DB::table('products')->where('status', 'active')->count(),
            'customersCount' => (int) DB::table('customers')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'invoicesCount' => (int) DB::table('sales_invoices')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'ordersCount' => (int) DB::table('sales_orders')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'stockUnits' => (int) DB::table('stock_balances')
                ->where('status', 'available')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->sum('quantity_units'),
            'gateLogsActive' => (int) DB::table('gate_logs')
                ->whereIn('status', ['arrived', 'admitted', 'offloading'])
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'gateLogsTotal' => (int) DB::table('gate_logs')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'grnsPending' => (int) DB::table('goods_receipts')
                ->whereIn('status', ['draft', 'counted', 'compared', 'signed'])
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'openPos' => (int) DB::table('purchase_orders')
                ->whereIn('status', ['draft', 'checked', 'approved', 'sent', 'confirmed', 'partly_received'])
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'supplierInvoicesOpen' => (int) DB::table('supplier_invoices')
                ->whereIn('status', ['registered', 'matched', 'approved'])
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'expensesTotal' => (string) Rounding::money((string) DB::table('operating_expenses')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->sum('amount')),
            'bankNet' => (string) Rounding::money((string) DB::table('bank_statement_lines')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->sum('amount')),
            'vehiclesCount' => (int) DB::table('vehicles')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'employeesCount' => (int) DB::table('employees')
                ->whereIn('status', ['active', 'on_leave'])
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'pendingLeave' => (int) DB::table('leave_requests')
                ->where('status', 'pending')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
            'usersCount' => (int) DB::table('users')->where('is_active', true)->count(),
            'branchesCount' => (int) DB::table('branches')->where('is_active', true)->count(),
            'pendingApprovals' => (int) DB::table('approval_requests')
                ->where('status', 'pending')
                ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
                ->count(),
        ];
    }

    /**
     * @return array{title: string, subtitle: string}
     */
    private function resolveHeroProfile(string $primaryRole, string $userName, string $branchName): array
    {
        $firstName = trim(explode(' ', $userName)[0] ?: $userName);

        return match ($primaryRole) {
            'Owner/General Manager' => [
                'title' => "Welcome, {$firstName} — Executive Command Center",
                'subtitle' => "Full visibility across {$branchName}: sales, cash, warehouse stock, fleet economics, and approvals.",
            ],
            'Operations Manager' => [
                'title' => "Welcome, {$firstName} — Branch Operations Hub",
                'subtitle' => "Coordinate incoming bottler trucks, warehouse loads, van routes, and fleet readiness in {$branchName}.",
            ],
            'Finance/Accountant' => [
                'title' => "Welcome, {$firstName} — Finance & Treasury Desk",
                'subtitle' => "Manage bottler invoices, supplier payments, bank statements, expenses, and financial statements for {$branchName}.",
            ],
            'Cashier' => [
                'title' => "Welcome, {$firstName} — Cashier Counter",
                'subtitle' => "Ring up depot sales, collect customer payments, reconcile evening van cash, and close the day in {$branchName}.",
            ],
            'Sales Manager', 'Order Desk' => [
                'title' => "Welcome, {$firstName} — Sales & Customer Desk",
                'subtitle' => "Create customer orders, track invoices, manage routes and credit accounts in {$branchName}.",
            ],
            'Warehouse Manager/Supervisor', 'Storekeeper', 'Picker/Checker/Loader' => [
                'title' => "Welcome, {$firstName} — Warehouse & Stock Desk",
                'subtitle' => "Receive Coca-Cola trucks (GRN), monitor FEFO loads, fulfill pick lists, and keep stock accurate in {$branchName}.",
            ],
            'Security Officer' => [
                'title' => "Welcome, {$firstName} — Gate Security Desk",
                'subtitle' => "Log incoming bottler trucks, verify delivery documents, release offloaded trucks, and check gate passes in {$branchName}.",
            ],
            'Empties Clerk' => [
                'title' => "Welcome, {$firstName} — Returnables & Empties Yard",
                'subtitle' => "Record returned glass bottles and crates, track customer balances, and reconcile bottler empties in {$branchName}.",
            ],
            'Salesman/Van driver', 'Dispatcher' => [
                'title' => "Welcome, {$firstName} — Van Route & Dispatch Desk",
                'subtitle' => "Prepare morning van loads, track route deliveries, and complete evening 4-way van settlements in {$branchName}.",
            ],
            'HR Officer' => [
                'title' => "Welcome, {$firstName} — HR & Payroll Desk",
                'subtitle' => "Track branch headcount, expiring driver licences, leave approvals, and monthly payroll runs for {$branchName}.",
            ],
            'System Administrator' => [
                'title' => "Welcome, {$firstName} — Administration Console",
                'subtitle' => 'Manage branches, user accounts, role permissions, system settings, data imports, and audit trails.',
            ],
            default => [
                'title' => "Welcome, {$firstName} — {$primaryRole}",
                'subtitle' => "Your assigned tools and daily guides for {$branchName}.",
            ],
        };
    }

    /**
     * @param  callable(list<string>): bool  $canAny
     * @return list<array{label: string, url: string, icon: string, primary: bool}>
     */
    private function resolveHeroActions(string $primaryRole, callable $canAny): array
    {
        $candidates = match ($primaryRole) {
            'Cashier' => [
                ['label' => 'Start a Sale (POS)', 'url' => url('/admin/cashier-pos'), 'icon' => 'heroicon-o-calculator', 'primary' => true, 'perms' => ['finance.receipts.create', 'sales.invoices.view']],
                ['label' => 'Van Settlement', 'url' => url('/admin/van-settlement'), 'icon' => 'heroicon-o-clipboard-document-check', 'primary' => false, 'perms' => ['van.settlements.view']],
                ['label' => 'Day Closings', 'url' => url('/admin/day-closings'), 'icon' => 'heroicon-o-moon', 'primary' => false, 'perms' => ['finance.receipts.create']],
            ],
            'Finance/Accountant' => [
                ['label' => 'Supplier Invoices', 'url' => url('/admin/supplier-invoices'), 'icon' => 'heroicon-o-document-currency-dollar', 'primary' => true, 'perms' => ['purchasing.bottler_invoices.view']],
                ['label' => 'Supplier Payments', 'url' => url('/admin/supplier-payments'), 'icon' => 'heroicon-o-credit-card', 'primary' => false, 'perms' => ['purchasing.bottler_invoices.view']],
                ['label' => 'Bank Statement', 'url' => url('/admin/bank-statements'), 'icon' => 'heroicon-o-building-library', 'primary' => false, 'perms' => ['finance.journals.view', 'finance.bank_confirmations.view']],
                ['label' => 'Owner View', 'url' => url('/admin/owner-dashboard'), 'icon' => 'heroicon-o-presentation-chart-line', 'primary' => false, 'perms' => ['reporting.reports.view']],
            ],
            'Security Officer' => [
                ['label' => 'Record Truck Arrival', 'url' => url('/admin/gate-logs/create'), 'icon' => 'heroicon-o-truck', 'primary' => true, 'perms' => ['receiving.gate_logs.create']],
                ['label' => 'Gate Logs', 'url' => url('/admin/gate-logs'), 'icon' => 'heroicon-o-clipboard-document-list', 'primary' => false, 'perms' => ['receiving.gate_logs.view']],
                ['label' => 'Gate Pass History', 'url' => url('/admin/gate-pass-history'), 'icon' => 'heroicon-o-shield-check', 'primary' => false, 'perms' => ['sales.invoices.view', 'receiving.gate_logs.view']],
            ],
            'Warehouse Manager/Supervisor', 'Storekeeper', 'Picker/Checker/Loader' => [
                ['label' => 'Warehouse Stock (Loads)', 'url' => url('/admin/batches'), 'icon' => 'heroicon-o-archive-box', 'primary' => true, 'perms' => ['warehouse.stock.view']],
                ['label' => 'Goods Receipts (GRN)', 'url' => url('/admin/goods-receipts'), 'icon' => 'heroicon-o-inbox-arrow-down', 'primary' => false, 'perms' => ['receiving.goods_receipts.view']],
                ['label' => 'Pick Lists', 'url' => url('/admin/pick-lists'), 'icon' => 'heroicon-o-queue-list', 'primary' => false, 'perms' => ['warehouse.stock.view']],
            ],
            'HR Officer' => [
                ['label' => 'Open HR Dashboard', 'url' => url('/admin/hr-dashboard'), 'icon' => 'heroicon-o-users', 'primary' => true, 'perms' => ['hr.employees.view']],
                ['label' => 'Employees', 'url' => url('/admin/employees'), 'icon' => 'heroicon-o-identification', 'primary' => false, 'perms' => ['hr.employees.view']],
                ['label' => 'Payroll Runs', 'url' => url('/admin/payroll-runs'), 'icon' => 'heroicon-o-banknotes', 'primary' => false, 'perms' => ['hr.payroll.view']],
            ],
            'Empties Clerk' => [
                ['label' => 'Record Empties Return', 'url' => url('/admin/empties-receipts'), 'icon' => 'heroicon-o-arrow-path', 'primary' => true, 'perms' => ['empties.empties_returns.view']],
                ['label' => 'Empties Balances', 'url' => url('/admin/empties-balances'), 'icon' => 'heroicon-o-scale', 'primary' => false, 'perms' => ['empties.empties_ledger.view']],
            ],
            'Salesman/Van driver', 'Dispatcher' => [
                ['label' => 'Dispatch Sheets', 'url' => url('/admin/dispatch-sheets'), 'icon' => 'heroicon-o-truck', 'primary' => true, 'perms' => ['van.loads.view']],
                ['label' => 'Van Settlement', 'url' => url('/admin/van-settlement'), 'icon' => 'heroicon-o-clipboard-document-check', 'primary' => false, 'perms' => ['van.settlements.view']],
            ],
            'System Administrator' => [
                ['label' => 'Role & Permission Matrix', 'url' => url('/admin/role-permission-matrix'), 'icon' => 'heroicon-o-shield-check', 'primary' => true, 'perms' => ['core.roles.view']],
                ['label' => 'Branches', 'url' => url('/admin/branches'), 'icon' => 'heroicon-o-building-office-2', 'primary' => false, 'perms' => ['core.branches.view']],
                ['label' => 'Audit Logs', 'url' => url('/admin/audit-logs'), 'icon' => 'heroicon-o-document-magnifying-glass', 'primary' => false, 'perms' => ['core.audit_logs.view']],
            ],
            default => [
                ['label' => 'Start a Sale (POS)', 'url' => url('/admin/cashier-pos'), 'icon' => 'heroicon-o-calculator', 'primary' => true, 'perms' => ['finance.receipts.create', 'sales.invoices.view']],
                ['label' => 'Owner View', 'url' => url('/admin/owner-dashboard'), 'icon' => 'heroicon-o-presentation-chart-line', 'primary' => false, 'perms' => ['reporting.reports.view']],
                ['label' => 'HR', 'url' => url('/admin/hr-dashboard'), 'icon' => 'heroicon-o-users', 'primary' => false, 'perms' => ['hr.employees.view']],
                ['label' => 'Fleet Costs', 'url' => url('/admin/fleet-cost-dashboard'), 'icon' => 'heroicon-o-truck', 'primary' => false, 'perms' => ['fleet.vehicles.view']],
            ],
        };

        $visible = [];
        foreach ($candidates as $action) {
            if ($canAny($action['perms'])) {
                $visible[] = [
                    'label' => $action['label'],
                    'url' => $action['url'],
                    'icon' => $action['icon'],
                    'primary' => $action['primary'],
                ];
            }
        }

        return $visible;
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  callable(list<string>): bool  $canAny
     * @return list<array<string, mixed>>
     */
    private function resolveRoleKpis(string $primaryRole, array $m, callable $canAny): array
    {
        $pool = [
            'stock' => [
                'perms' => ['warehouse.stock.view'],
                'label' => 'Available Stock',
                'value' => number_format($m['stockUnits']),
                'unit' => 'base units',
                'meta_label' => 'Active Coca-Cola SKUs',
                'meta_value' => number_format($m['productsCount']),
                'icon' => 'heroicon-o-archive-box',
                'tone' => 'crimson',
            ],
            'sales' => [
                'perms' => ['sales.invoices.view', 'sales.orders.view', 'finance.receipts.create'],
                'label' => 'Sales Activity',
                'value' => number_format($m['invoicesCount']),
                'unit' => 'invoices',
                'meta_label' => 'Registered Customers',
                'meta_value' => number_format($m['customersCount']),
                'icon' => 'heroicon-o-document-text',
                'tone' => 'blue',
            ],
            'bank' => [
                'perms' => ['finance.journals.view', 'finance.bank_confirmations.view'],
                'label' => 'Net Bank Position',
                'value' => 'ETB '.$m['bankNet'],
                'unit' => null,
                'meta_label' => 'Operating Expenses',
                'meta_value' => 'ETB '.$m['expensesTotal'],
                'icon' => 'heroicon-o-building-library',
                'tone' => 'emerald',
            ],
            'purchasing' => [
                'perms' => ['purchasing.purchase_orders.view', 'purchasing.bottler_invoices.view'],
                'label' => 'Purchasing Pipeline',
                'value' => number_format($m['openPos']),
                'unit' => 'open POs',
                'meta_label' => 'Open Bottler Invoices',
                'meta_value' => number_format($m['supplierInvoicesOpen']),
                'icon' => 'heroicon-o-clipboard-document-list',
                'tone' => 'amber',
            ],
            'gate' => [
                'perms' => ['receiving.gate_logs.view'],
                'label' => 'Trucks at Gate',
                'value' => number_format($m['gateLogsActive']),
                'unit' => 'active',
                'meta_label' => 'Total Gate Logs',
                'meta_value' => number_format($m['gateLogsTotal']),
                'icon' => 'heroicon-o-truck',
                'tone' => 'amber',
            ],
            'grn' => [
                'perms' => ['receiving.goods_receipts.view'],
                'label' => 'Pending GRNs',
                'value' => number_format($m['grnsPending']),
                'unit' => 'in progress',
                'meta_label' => 'Active Gate Trucks',
                'meta_value' => number_format($m['gateLogsActive']),
                'icon' => 'heroicon-o-inbox-arrow-down',
                'tone' => 'blue',
            ],
            'fleet' => [
                'perms' => ['fleet.vehicles.view'],
                'label' => 'Fleet Readiness',
                'value' => number_format($m['vehiclesCount']),
                'unit' => 'vehicles',
                'meta_label' => 'Pending Approvals',
                'meta_value' => number_format($m['pendingApprovals']),
                'icon' => 'heroicon-o-truck',
                'tone' => $m['pendingApprovals'] > 0 ? 'amber' : 'slate',
            ],
            'hr' => [
                'perms' => ['hr.employees.view'],
                'label' => 'Active Workforce',
                'value' => number_format($m['employeesCount']),
                'unit' => 'employees',
                'meta_label' => 'Pending Leave Requests',
                'meta_value' => number_format($m['pendingLeave']),
                'icon' => 'heroicon-o-users',
                'tone' => $m['pendingLeave'] > 0 ? 'amber' : 'blue',
            ],
            'admin' => [
                'perms' => ['core.users.view', 'core.branches.view'],
                'label' => 'Platform Users',
                'value' => number_format($m['usersCount']),
                'unit' => 'active',
                'meta_label' => 'Active Branches',
                'meta_value' => number_format($m['branchesCount']),
                'icon' => 'heroicon-o-shield-check',
                'tone' => 'slate',
            ],
        ];

        $priorityOrder = match ($primaryRole) {
            'Finance/Accountant' => ['bank', 'purchasing', 'sales', 'fleet'],
            'Cashier' => ['sales', 'stock'],
            'Security Officer' => ['gate', 'grn', 'sales'],
            'Warehouse Manager/Supervisor', 'Storekeeper', 'Picker/Checker/Loader' => ['stock', 'grn', 'gate'],
            'HR Officer' => ['hr', 'admin'],
            'System Administrator' => ['admin', 'fleet'],
            'Sales Manager', 'Order Desk' => ['sales', 'purchasing', 'stock'],
            default => ['stock', 'sales', 'bank', 'fleet', 'purchasing', 'hr', 'admin'],
        };

        $selected = [];
        foreach ($priorityOrder as $key) {
            if (! isset($pool[$key])) {
                continue;
            }
            if ($canAny($pool[$key]['perms'])) {
                $kpi = $pool[$key];
                unset($kpi['perms']);
                $selected[] = $kpi;
            }
            if (count($selected) >= 4) {
                break;
            }
        }

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  callable(list<string>): bool  $canAny
     * @return list<array<string, mixed>>
     */
    private function resolveRoleCards(array $m, callable $canAny): array
    {
        $allCards = [
            // Daily Sales & Customers
            [
                'perms' => ['finance.receipts.create', 'sales.invoices.view'],
                'group' => 'Daily Sales & Customers',
                'title' => 'Cashier Counter (POS)',
                'stat' => number_format($m['productsCount']).' products · '.number_format($m['invoicesCount']).' invoices',
                'desc' => 'Pick Coca-Cola drinks, choose registered or walk-in customer, and collect payment.',
                'when' => 'Use this first whenever a customer comes to the depot counter to buy drinks.',
                'keywords' => 'pos sell cashier counter payment walk-in buy drinks receipt cash',
                'url' => url('/admin/cashier-pos'),
                'badge' => 'Start Here',
                'icon' => 'heroicon-o-calculator',
                'tone' => 'crimson',
            ],
            [
                'perms' => ['sales.invoices.view', 'sales.orders.view'],
                'group' => 'Daily Sales & Customers',
                'title' => 'Sales Orders & Invoices',
                'stat' => number_format($m['invoicesCount']).' invoices · '.number_format($m['ordersCount']).' orders',
                'desc' => 'Create customer orders, issue invoices (FS # optional for van sales), and print gate passes.',
                'when' => 'Use this for credit sales, large orders, or re-printing an invoice or gate pass.',
                'keywords' => 'invoice order sales gate pass fs number print credit bill',
                'url' => url('/admin/sales-invoices'),
                'badge' => 'Sales',
                'icon' => 'heroicon-o-document-text',
                'tone' => 'crimson',
            ],
            [
                'perms' => ['parties.customers.view'],
                'group' => 'Daily Sales & Customers',
                'title' => 'Customers',
                'stat' => number_format($m['customersCount']).' customers',
                'desc' => 'Add new shops or hotels with phone, licence no, credit limit, and delivery route.',
                'when' => 'Use this before selling to a new shop or when updating a customer credit limit.',
                'keywords' => 'customer shop client hotel licence credit limit route register add new',
                'url' => url('/admin/customers'),
                'badge' => 'Parties',
                'icon' => 'heroicon-o-user-group',
                'tone' => 'crimson',
            ],

            // Gate, Receiving & Warehouse
            [
                'perms' => ['receiving.gate_logs.view'],
                'group' => 'Gate, Warehouse & Purchasing',
                'title' => 'Gate Logs (Incoming Trucks)',
                'stat' => number_format($m['gateLogsActive']).' active · '.number_format($m['gateLogsTotal']).' total',
                'desc' => 'Record arriving Coca-Cola trucks, link the PO, finish offloading, and auto-create Load batches.',
                'when' => 'Use this the moment a bottler supply truck arrives at the depot gate.',
                'keywords' => 'gate log truck arrival security offload release bottler load number',
                'url' => url('/admin/gate-logs'),
                'badge' => 'Gate',
                'icon' => 'heroicon-o-truck',
                'tone' => 'amber',
            ],
            [
                'perms' => ['receiving.goods_receipts.view'],
                'group' => 'Gate, Warehouse & Purchasing',
                'title' => 'Goods Receipts (GRN)',
                'stat' => number_format($m['grnsPending']).' pending GRNs',
                'desc' => 'Count offloaded cases, record breakage or shortages, collect sign-offs, and post to stock.',
                'when' => 'Use this during and right after offloading a bottler truck into the warehouse.',
                'keywords' => 'grn goods receipt receive count unload warehouse breakage',
                'url' => url('/admin/goods-receipts'),
                'badge' => 'Receiving',
                'icon' => 'heroicon-o-inbox-arrow-down',
                'tone' => 'amber',
            ],
            [
                'perms' => ['warehouse.stock.view'],
                'group' => 'Gate, Warehouse & Purchasing',
                'title' => 'Warehouse Stock (Loads)',
                'stat' => number_format($m['stockUnits']).' base units',
                'desc' => 'View stock by Load Number, check expiry dates, and follow FEFO rotation.',
                'when' => 'Use this to check available stock or which older load should go out first.',
                'keywords' => 'stock warehouse load batch inventory expiry fefo quantity count store',
                'url' => url('/admin/batches'),
                'badge' => 'Warehouse',
                'icon' => 'heroicon-o-archive-box',
                'tone' => 'amber',
            ],
            [
                'perms' => ['catalog.products.view'],
                'group' => 'Gate, Warehouse & Purchasing',
                'title' => 'Products & Prices',
                'stat' => number_format($m['productsCount']).' active SKUs',
                'desc' => 'Check Coca-Cola drink varieties, case sizes, selling prices, and returnable crate rules.',
                'when' => 'Use this to check today’s price per case or returnable deposit rules.',
                'keywords' => 'product price sku coca cola crate bottle rgb returnable catalog list',
                'url' => url('/admin/products'),
                'badge' => 'Catalog',
                'icon' => 'heroicon-o-cube',
                'tone' => 'amber',
            ],
            [
                'perms' => ['purchasing.purchase_orders.view'],
                'group' => 'Gate, Warehouse & Purchasing',
                'title' => 'Purchase Orders',
                'stat' => number_format($m['openPos']).' open POs',
                'desc' => 'Create and approve bottler replenishment orders and link directly to Gate Logs & Invoices.',
                'when' => 'Use this to order fresh Coca-Cola stock from East Africa Bottling S.C.',
                'keywords' => 'purchase order po replenishment bottler buy order coca cola',
                'url' => url('/admin/purchase-orders'),
                'badge' => 'Purchasing',
                'icon' => 'heroicon-o-clipboard-document-list',
                'tone' => 'amber',
            ],
            [
                'perms' => ['empties.empties_ledger.view', 'empties.empties_returns.view'],
                'group' => 'Gate, Warehouse & Purchasing',
                'title' => 'Empties & Returnables',
                'stat' => 'Bottles & Crates Ledger',
                'desc' => 'Record returned glass bottles and crates and check customer & bottler deposit balances.',
                'when' => 'Use this when customers return empty crates or when reconciling empties with Coca-Cola.',
                'keywords' => 'empties rgb bottle crate returnable deposit yard',
                'url' => url('/admin/empties-receipts'),
                'badge' => 'Empties',
                'icon' => 'heroicon-o-arrow-path',
                'tone' => 'blue',
            ],

            // Finance & Money
            [
                'perms' => ['purchasing.bottler_invoices.view'],
                'group' => 'Finance & Money',
                'title' => 'Supplier Invoices & Payments',
                'stat' => number_format($m['supplierInvoicesOpen']).' open bottler invoices',
                'desc' => 'Register bottler invoices (auto-filled from Gate Log/PO) and create bank payments with receipt photos.',
                'when' => 'Use this when Finance receives a Gate Log notification to process the bottler invoice & payment.',
                'keywords' => 'supplier invoice payment bottler coca cola bank slip receipt photo wht',
                'url' => url('/admin/supplier-invoices'),
                'badge' => 'Payables',
                'icon' => 'heroicon-o-document-currency-dollar',
                'tone' => 'emerald',
            ],
            [
                'perms' => ['finance.journals.view', 'finance.bank_confirmations.view'],
                'group' => 'Finance & Money',
                'title' => 'Bank Statement',
                'stat' => "Net ETB {$m['bankNet']}",
                'desc' => 'Record bank deposits and withdrawals, filter by bank and date, and export CSV.',
                'when' => 'Use this daily to log cash deposits, customer transfers, and check your bank balance.',
                'keywords' => 'bank statement deposit transfer money balance credit debit csv finance',
                'url' => url('/admin/bank-statements'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-building-library',
                'tone' => 'emerald',
            ],
            [
                'perms' => ['finance.journals.view', 'finance.receipts.view'],
                'group' => 'Finance & Money',
                'title' => 'Operating Expenses',
                'stat' => "ETB {$m['expensesTotal']}",
                'desc' => 'Log daily spending such as transport, loading/unloading labor, utilities, and receipts.',
                'when' => 'Use this whenever cash is spent on branch operations so daily cash stays balanced.',
                'keywords' => 'expense spending cost transport labor loading utilities petty cash receipt',
                'url' => url('/admin/expenses'),
                'badge' => 'Finance',
                'icon' => 'heroicon-o-receipt-percent',
                'tone' => 'emerald',
            ],
            [
                'perms' => ['finance.journals.view'],
                'group' => 'Finance & Money',
                'title' => 'Financial Statements',
                'stat' => 'Trial Balance · P&L · BS',
                'desc' => 'View live accounting summaries: Trial Balance, Income Statement, and Balance Sheet.',
                'when' => 'Use this for month-end accounting reviews, profit checks, and audits.',
                'keywords' => 'accounting trial balance profit loss p&l income balance sheet finance report',
                'url' => url('/admin/financial-statements'),
                'badge' => 'Accounting',
                'icon' => 'heroicon-o-scale',
                'tone' => 'emerald',
            ],

            // Fleet, Vans, HR & Reports
            [
                'perms' => ['van.settlements.view', 'van.loads.view'],
                'group' => 'Fleet, Vans, HR & Reports',
                'title' => 'Van Daily Settlement',
                'stat' => '4-way sign-off',
                'desc' => 'Close out each sales van at end of day: opening load, top-ups, breakage, returns, and cash.',
                'when' => 'Use this every evening when a sales van returns from its route.',
                'keywords' => 'van settlement driver salesman route cash breakage returns empties reconcile',
                'url' => url('/admin/van-settlement'),
                'badge' => 'Van',
                'icon' => 'heroicon-o-clipboard-document-check',
                'tone' => 'blue',
            ],
            [
                'perms' => ['fleet.vehicles.view'],
                'group' => 'Fleet, Vans, HR & Reports',
                'title' => 'Fleet Operations & Costs',
                'stat' => number_format($m['vehiclesCount']).' vehicles',
                'desc' => 'Manage trucks and vans, insurance expiry alerts, fuel logs, work orders, and cost per case.',
                'when' => 'Use this to record fuel, check vehicle maintenance, or review fleet efficiency.',
                'keywords' => 'fleet truck vehicle fuel diesel maintenance repair insurance driver',
                'url' => url('/admin/fleet-operations'),
                'badge' => 'Fleet',
                'icon' => 'heroicon-o-truck',
                'tone' => 'blue',
            ],
            [
                'perms' => ['hr.employees.view', 'hr.payroll.view'],
                'group' => 'Fleet, Vans, HR & Reports',
                'title' => 'HR & Payroll Dashboard',
                'stat' => number_format($m['employeesCount']).' staff · '.number_format($m['pendingLeave']).' leave pending',
                'desc' => 'Monitor branch headcount, expiring driver licences, leave approvals, and payroll runs.',
                'when' => 'Use this daily for HR compliance checks and monthly payroll processing.',
                'keywords' => 'hr employees payroll salary leave licence staff headcount',
                'url' => url('/admin/hr-dashboard'),
                'badge' => 'HR',
                'icon' => 'heroicon-o-users',
                'tone' => 'blue',
            ],
            [
                'perms' => ['reporting.reports.view'],
                'group' => 'Fleet, Vans, HR & Reports',
                'title' => 'Owner Dashboard & Reports',
                'stat' => number_format($m['pendingApprovals']).' pending approvals · 57 reports',
                'desc' => 'KPI scorecards, cash & stock valuation, branch comparisons, and Excel/PDF exports.',
                'when' => 'Use this for management meetings, branch comparisons, and executive exports.',
                'keywords' => 'owner manager executive report kpi export excel pdf summary dashboard',
                'url' => url('/admin/owner-dashboard'),
                'badge' => 'Executive',
                'icon' => 'heroicon-o-presentation-chart-line',
                'tone' => 'slate',
            ],
            [
                'perms' => ['core.users.view', 'core.roles.view', 'core.settings.view'],
                'group' => 'System Administration',
                'title' => 'Users, Roles & Permissions',
                'stat' => number_format($m['usersCount']).' users · '.number_format($m['branchesCount']).' branches',
                'desc' => 'Manage staff accounts, branch access, and the role permission matrix.',
                'when' => 'Use this to onboard new staff or adjust role access.',
                'keywords' => 'admin users roles permissions security branch access settings',
                'url' => url('/admin/role-permission-matrix'),
                'badge' => 'Admin',
                'icon' => 'heroicon-o-shield-check',
                'tone' => 'slate',
            ],
            [
                'perms' => ['core.audit_logs.view'],
                'group' => 'System Administration',
                'title' => 'Audit Logs & Settings',
                'stat' => 'Immutable audit trail',
                'desc' => 'Review system activity logs, branch settings, and document sequences.',
                'when' => 'Use this to trace changes or configure branch rules.',
                'keywords' => 'audit log history settings configuration system admin',
                'url' => url('/admin/audit-logs'),
                'badge' => 'Audit',
                'icon' => 'heroicon-o-document-magnifying-glass',
                'tone' => 'slate',
            ],
        ];

        $visible = [];
        foreach ($allCards as $card) {
            if ($canAny($card['perms'])) {
                unset($card['perms']);
                $visible[] = $card;
            }
        }

        return $visible;
    }

    /**
     * @param  callable(list<string>): bool  $canAny
     * @return list<array<string, mixed>>
     */
    private function resolveRoleWorkflows(callable $canAny): array
    {
        $allWorkflows = [
            [
                'perms' => ['finance.receipts.create', 'sales.orders.create'],
                'id' => 'depot-sale',
                'label' => 'Sell at Depot',
                'icon' => 'heroicon-o-shopping-bag',
                'summary' => 'Follow these 4 steps when a walk-in or account customer buys drinks at the depot.',
                'steps' => [
                    ['title' => 'Pick Products at POS', 'desc' => 'Select available Coca-Cola drinks and case quantities into the cart.', 'url' => url('/admin/cashier-pos'), 'cta' => 'Open Cashier POS'],
                    ['title' => 'Select Customer', 'desc' => 'Choose a registered shop or enter the walk-in customer ID number.', 'url' => url('/admin/cashier-pos'), 'cta' => 'Continue in POS'],
                    ['title' => 'Collect Payment & Invoice', 'desc' => 'Record Cash/Bank payment and print the Invoice & Gate Pass.', 'url' => url('/admin/sales-invoices'), 'cta' => 'View Invoices'],
                    ['title' => 'Log Returned Empties', 'desc' => 'If the customer brought back empty crates, record them to credit their deposit.', 'url' => url('/admin/empties-receipts'), 'cta' => 'Record Empties'],
                ],
            ],
            [
                'perms' => ['receiving.gate_logs.create', 'receiving.goods_receipts.create', 'purchasing.purchase_orders.create'],
                'id' => 'receive-stock',
                'label' => 'Receive Coca-Cola Stock',
                'icon' => 'heroicon-o-truck',
                'summary' => 'Follow these 4 steps when a supply truck arrives from the Coca-Cola bottler.',
                'steps' => [
                    ['title' => 'Log Truck at Gate', 'desc' => 'Pick the Purchase Order — Load Number fills automatically and Finance is notified.', 'url' => url('/admin/gate-logs/create'), 'cta' => 'Record Gate Arrival'],
                    ['title' => 'Finish Offloading & Release', 'desc' => 'Releasing the truck automatically adds products to Batches with the Load Number.', 'url' => url('/admin/gate-logs'), 'cta' => 'Open Gate Logs'],
                    ['title' => 'Post Goods Receipt (GRN)', 'desc' => 'Confirm counted cases and post the GRN to make stock available for sale.', 'url' => url('/admin/goods-receipts'), 'cta' => 'Open Goods Receipts'],
                    ['title' => 'Verify Warehouse Loads', 'desc' => 'Check live stock quantities and expiry dates under the Load Number.', 'url' => url('/admin/batches'), 'cta' => 'View Batches'],
                ],
            ],
            [
                'perms' => ['purchasing.bottler_invoices.create', 'purchasing.bottler_invoices.approve'],
                'id' => 'supplier-pay',
                'label' => 'Bottler Invoice & Payment',
                'icon' => 'heroicon-o-document-currency-dollar',
                'summary' => 'Follow these 4 steps after receiving a Gate Log notification to pay the bottler.',
                'steps' => [
                    ['title' => 'Register Supplier Invoice', 'desc' => 'Open from the notification — Supplier, Load #, and products pre-fill automatically.', 'url' => url('/admin/supplier-invoices/create'), 'cta' => 'Create Invoice'],
                    ['title' => 'Approve Supplier Invoice', 'desc' => 'Verify tax breakdown (A–I) and approve to notify Finance for payment.', 'url' => url('/admin/supplier-invoices'), 'cta' => 'Review Invoices'],
                    ['title' => 'Create Supplier Payment', 'desc' => 'Amounts fill automatically — just pick Bank Account, Tx Ref, and upload slip photo.', 'url' => url('/admin/supplier-payments/create'), 'cta' => 'Create Payment'],
                    ['title' => 'Approve & Mark Paid', 'desc' => 'Manager approves payment, then Finance marks it Paid to post to ledger.', 'url' => url('/admin/supplier-payments'), 'cta' => 'Open Payments'],
                ],
            ],
            [
                'perms' => ['van.loads.view', 'van.settlements.view'],
                'id' => 'van-route',
                'label' => 'Van Route & Settlement',
                'icon' => 'heroicon-o-clipboard-document-check',
                'summary' => 'Follow these 4 steps from morning van loading to evening 4-way sign-off.',
                'steps' => [
                    ['title' => 'Load & Dispatch Van', 'desc' => 'Prepare the morning dispatch sheet listing all cases loaded onto the van.', 'url' => url('/admin/dispatch-sheets'), 'cta' => 'Open Dispatch Sheets'],
                    ['title' => 'Record Route Invoices', 'desc' => 'Review customer sales made on the route (FS # optional for van sales).', 'url' => url('/admin/sales-invoices'), 'cta' => 'Open Sales Invoices'],
                    ['title' => 'Evening Van Settlement', 'desc' => 'Reconcile opening load, sold cases, returns, empties, breakage, and cash.', 'url' => url('/admin/van-settlement'), 'cta' => 'Start Settlement'],
                    ['title' => 'Log Cash Bank Deposit', 'desc' => 'Record the banked cash deposit on the Bank Statement.', 'url' => url('/admin/bank-statements'), 'cta' => 'Open Bank Statement'],
                ],
            ],
            [
                'perms' => ['hr.employees.view', 'hr.payroll.view'],
                'id' => 'hr-cycle',
                'label' => 'HR & Monthly Payroll',
                'icon' => 'heroicon-o-users',
                'summary' => 'Follow these 3 steps to keep branch staff records, licences, and payroll up to date.',
                'steps' => [
                    ['title' => 'Check Licences & Leave', 'desc' => 'Review expiring driver licences (30 days) and pending leave requests.', 'url' => url('/admin/hr-dashboard'), 'cta' => 'Open HR Dashboard'],
                    ['title' => 'Verify Staff Records', 'desc' => 'Ensure active employees, salaries, and branch assignments are current.', 'url' => url('/admin/employees'), 'cta' => 'Open Employees'],
                    ['title' => 'Process Payroll Run', 'desc' => 'Calculate monthly payroll, submit for GM approval, and post.', 'url' => url('/admin/payroll-runs'), 'cta' => 'Open Payroll Runs'],
                ],
            ],
        ];

        $visible = [];
        foreach ($allWorkflows as $wf) {
            if ($canAny($wf['perms'])) {
                unset($wf['perms']);
                $visible[] = $wf;
            }
        }

        return $visible;
    }

    /**
     * @param  callable(list<string>): bool  $canAny
     * @return list<array{term: string, def: string}>
     */
    private function resolveRoleGlossary(callable $canAny): array
    {
        $items = [
            [
                'perms' => [],
                'term' => 'Branch Switcher (Top Right)',
                'def' => 'Shows which branch you are working in (Shashemene or Kofele). Managers can switch branches or pick "Consolidated" for read-only totals.',
            ],
            [
                'perms' => ['warehouse.stock.view', 'receiving.goods_receipts.view', 'receiving.gate_logs.view'],
                'term' => 'Load Number (Batch) & FEFO',
                'def' => 'Every Coca-Cola delivery gets a Load Number with its expiry date. FEFO means "First Expired, First Out" — always issue older loads first.',
            ],
            [
                'perms' => ['receiving.goods_receipts.view', 'receiving.gate_logs.view'],
                'term' => 'GRN (Goods Receipt Note)',
                'def' => 'The official warehouse count recorded when a bottler truck unloads. Posting a GRN adds the received cases into sellable stock.',
            ],
            [
                'perms' => ['empties.empties_ledger.view', 'sales.invoices.view', 'finance.receipts.create'],
                'term' => 'Empties / RGB (Returnables)',
                'def' => 'Returnable Glass Bottles and plastic crates. The system tracks deposits for empty cases held by customers and owed to the bottler.',
            ],
            [
                'perms' => ['van.settlements.view', 'van.loads.view'],
                'term' => 'Van 4-Way Settlement',
                'def' => 'End-of-day check where Warehouse, Empties Clerk, Cashier, and Salesman confirm Loaded Cases = Sold + Returned + Breakage, and Cash matches sales.',
            ],
            [
                'perms' => ['sales.invoices.view', 'finance.receipts.create'],
                'term' => 'FS # (Fiscal Sales Number)',
                'def' => 'The fiscal receipt number from the cash register machine. Required for standard counter receipts and optional for van route invoices.',
            ],
        ];

        $visible = [];
        foreach ($items as $item) {
            if ($canAny($item['perms'])) {
                $visible[] = ['term' => $item['term'], 'def' => $item['def']];
            }
        }

        return $visible;
    }
}
