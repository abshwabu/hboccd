<?php

namespace App\Modules\Core\Database\Seeders;

use App\Modules\Core\Services\PermissionRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * All 16 official OCCD ERP roles.
     *
     * @var list<string>
     */
    public const array ROLES = [
        'Owner/General Manager',
        'Operations Manager',
        'Sales Manager',
        'Warehouse Manager/Supervisor',
        'Storekeeper',
        'Picker/Checker/Loader',
        'Cashier',
        'Empties Clerk',
        'Salesman/Van driver',
        'Dispatcher',
        'Security Officer',
        'Finance/Accountant',
        'HR Officer',
        'Quality and Safety Officer',
        'Order Desk',
        'System Administrator',
    ];

    public static function registerBaselinePermissions(): void
    {
        PermissionRegistry::register('core', ['branches', 'users', 'roles', 'settings', 'approval_rules', 'audit_logs', 'deviations'], ['view', 'create', 'edit', 'approve', 'export']);
        PermissionRegistry::register('core', ['downtime'], ['backdate']);
        PermissionRegistry::register('catalog', ['products', 'price_lists'], ['view', 'create', 'edit', 'approve', 'export', 'view_cost']);
        PermissionRegistry::register('parties', ['customers'], ['view', 'create', 'edit', 'approve', 'export', 'view_pii']);
        PermissionRegistry::register('parties', ['suppliers', 'banks', 'routes', 'reason_codes'], ['view', 'create', 'edit', 'export']);
        PermissionRegistry::register('warehouse', ['stock', 'transfers', 'counts'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export', 'view_cost']);
        PermissionRegistry::register('purchasing', ['purchase_orders', 'bottler_invoices'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export', 'view_cost']);
        PermissionRegistry::register('receiving', ['goods_receipts', 'checklists', 'gate_logs'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export']);
        PermissionRegistry::register('empties', ['empties_ledger', 'empties_returns'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export']);
        PermissionRegistry::register('sales', ['orders', 'invoices'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export', 'view_cost']);
        PermissionRegistry::register('van', ['loads', 'settlements'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export']);
        PermissionRegistry::register('credit', ['limits', 'approvals'], ['view', 'create', 'edit', 'approve', 'export']);
        PermissionRegistry::register('finance', ['receipts', 'journals', 'bank_confirmations'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export', 'view_cost']);
        PermissionRegistry::register('hr', ['employees', 'payroll'], ['view', 'create', 'edit', 'approve', 'export', 'view_cost']);
        PermissionRegistry::register('fleet', ['vehicles', 'fuel_logs'], ['view', 'create', 'edit', 'approve', 'export', 'view_cost']);
        PermissionRegistry::register('reporting', ['reports'], ['view', 'export', 'view_cost']);
        PermissionRegistry::register('documents', ['prints'], ['view', 'export']);
        PermissionRegistry::register('migration', ['imports'], ['view', 'create', 'post']);
    }

    public function run(): void
    {
        self::registerBaselinePermissions();
        PermissionRegistry::sync('web');

        $allPermissions = PermissionRegistry::all();

        $rolePermissions = [
            'Owner/General Manager' => $allPermissions,
            'System Administrator' => $this->filterByPrefix($allPermissions, ['core.', 'migration.', 'documents.']),
            'Operations Manager' => array_merge($this->filterByPrefix($allPermissions, ['warehouse.', 'purchasing.', 'receiving.', 'empties.', 'sales.', 'van.', 'fleet.', 'reporting.', 'documents.']), ['parties.suppliers.view', 'parties.routes.view', 'parties.routes.create', 'parties.routes.edit', 'parties.reason_codes.view', 'parties.reason_codes.create', 'parties.reason_codes.edit']),
            'Sales Manager' => array_merge($this->filterByPrefix($allPermissions, ['catalog.', 'parties.', 'sales.', 'van.', 'credit.', 'reporting.', 'documents.']), ['purchasing.purchase_orders.view', 'purchasing.purchase_orders.create', 'purchasing.purchase_orders.edit', 'purchasing.purchase_orders.approve']),
            'Warehouse Manager/Supervisor' => $this->filterByPrefix($allPermissions, ['warehouse.', 'receiving.', 'empties.', 'van.loads.', 'documents.']),
            'Storekeeper' => ['warehouse.stock.view', 'warehouse.transfers.view', 'warehouse.transfers.create', 'warehouse.counts.view', 'warehouse.counts.create', 'receiving.goods_receipts.view', 'receiving.goods_receipts.create', 'receiving.checklists.view', 'receiving.checklists.create', 'receiving.gate_logs.view', 'van.loads.view', 'van.loads.create'],
            'Picker/Checker/Loader' => ['warehouse.stock.view', 'receiving.goods_receipts.view', 'receiving.checklists.view', 'receiving.checklists.create', 'van.loads.view', 'sales.orders.view'],
            'Cashier' => ['parties.customers.view', 'parties.customers.view_pii', 'sales.invoices.view', 'finance.receipts.view', 'finance.receipts.create', 'finance.receipts.post', 'van.settlements.view', 'van.settlements.create', 'documents.prints.view'],
            'Empties Clerk' => ['empties.empties_ledger.view', 'empties.empties_returns.view', 'empties.empties_returns.create', 'empties.empties_returns.post', 'documents.prints.view'],
            'Salesman/Van driver' => ['van.loads.view', 'van.settlements.view', 'parties.customers.view', 'catalog.products.view', 'documents.prints.view'],
            'Dispatcher' => ['sales.orders.view', 'van.loads.view', 'van.loads.create', 'fleet.vehicles.view', 'receiving.checklists.view', 'receiving.checklists.create', 'documents.prints.view'],
            'Security Officer' => ['receiving.goods_receipts.view', 'receiving.checklists.view', 'receiving.checklists.create', 'receiving.gate_logs.view', 'receiving.gate_logs.create', 'receiving.gate_logs.edit', 'van.loads.view', 'sales.invoices.view', 'documents.prints.view'],
            'Finance/Accountant' => array_merge($this->filterByPrefix($allPermissions, ['finance.', 'purchasing.', 'credit.', 'sales.invoices.', 'van.settlements.', 'reporting.', 'documents.']), ['parties.customers.view', 'parties.customers.view_pii', 'parties.suppliers.view', 'parties.banks.view', 'parties.banks.create', 'parties.banks.edit']),
            'HR Officer' => $this->filterByPrefix($allPermissions, ['hr.', 'core.users.view', 'documents.']),
            'Quality and Safety Officer' => ['warehouse.stock.view', 'warehouse.counts.view', 'receiving.goods_receipts.view', 'receiving.checklists.view', 'receiving.checklists.create', 'receiving.checklists.edit', 'receiving.gate_logs.view', 'fleet.vehicles.view', 'reporting.reports.view'],
            'Order Desk' => ['parties.customers.view', 'parties.customers.create', 'parties.customers.view_pii', 'catalog.products.view', 'sales.orders.view', 'sales.orders.create', 'sales.orders.edit', 'sales.invoices.view', 'sales.invoices.create', 'documents.prints.view'],
        ];

        $now = now();
        DB::table('roles')->insertOrIgnore(array_map(
            static fn (string $roleName): array => [
                'name' => $roleName,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::ROLES,
        ));

        /** @var array<string, int> $roleIds */
        $roleIds = DB::table('roles')
            ->where('guard_name', 'web')
            ->whereIn('name', self::ROLES)
            ->pluck('id', 'name')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var array<string, int> $permissionIds */
        $permissionIds = DB::table('permissions')
            ->where('guard_name', 'web')
            ->pluck('id', 'name')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        DB::table('role_has_permissions')
            ->whereIn('role_id', array_values($roleIds))
            ->delete();

        $pivotRows = [];
        foreach (self::ROLES as $roleName) {
            $roleId = $roleIds[$roleName] ?? null;
            if ($roleId === null) {
                continue;
            }

            foreach (array_unique($rolePermissions[$roleName]) as $permName) {
                $permId = $permissionIds[$permName] ?? null;
                if ($permId !== null) {
                    $pivotRows[] = [
                        'permission_id' => $permId,
                        'role_id' => $roleId,
                    ];
                }
            }
        }

        foreach (array_chunk($pivotRows, 500) as $chunk) {
            DB::table('role_has_permissions')->insertOrIgnore($chunk);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $prefixes
     * @return list<string>
     */
    private function filterByPrefix(array $permissions, array $prefixes): array
    {
        return array_values(array_filter(
            $permissions,
            static function (string $permission) use ($prefixes): bool {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($permission, $prefix)) {
                        return true;
                    }
                }

                return false;
            },
        ));
    }
}
