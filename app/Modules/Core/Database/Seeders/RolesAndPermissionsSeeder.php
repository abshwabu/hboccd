<?php

namespace App\Modules\Core\Database\Seeders;

use App\Modules\Core\Services\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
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
        PermissionRegistry::register('receiving', ['goods_receipts'], ['view', 'create', 'edit', 'approve', 'post', 'reverse', 'export']);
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
            'Sales Manager' => $this->filterByPrefix($allPermissions, ['catalog.', 'parties.', 'sales.', 'van.', 'credit.', 'reporting.', 'documents.']),
            'Warehouse Manager/Supervisor' => $this->filterByPrefix($allPermissions, ['warehouse.', 'receiving.', 'empties.', 'van.loads.', 'documents.']),
            'Storekeeper' => ['warehouse.stock.view', 'warehouse.transfers.view', 'warehouse.transfers.create', 'warehouse.counts.view', 'warehouse.counts.create', 'receiving.goods_receipts.view', 'receiving.goods_receipts.create', 'van.loads.view', 'van.loads.create'],
            'Picker/Checker/Loader' => ['warehouse.stock.view', 'receiving.goods_receipts.view', 'van.loads.view', 'sales.orders.view'],
            'Cashier' => ['parties.customers.view', 'parties.customers.view_pii', 'sales.invoices.view', 'finance.receipts.view', 'finance.receipts.create', 'finance.receipts.post', 'van.settlements.view', 'van.settlements.create', 'documents.prints.view'],
            'Empties Clerk' => ['empties.empties_ledger.view', 'empties.empties_returns.view', 'empties.empties_returns.create', 'empties.empties_returns.post', 'documents.prints.view'],
            'Salesman/Van driver' => ['van.loads.view', 'van.settlements.view', 'parties.customers.view', 'catalog.products.view', 'documents.prints.view'],
            'Dispatcher' => ['sales.orders.view', 'van.loads.view', 'van.loads.create', 'fleet.vehicles.view', 'documents.prints.view'],
            'Security Officer' => ['receiving.goods_receipts.view', 'van.loads.view', 'sales.invoices.view', 'documents.prints.view'],
            'Finance/Accountant' => array_merge($this->filterByPrefix($allPermissions, ['finance.', 'purchasing.', 'credit.', 'sales.invoices.', 'van.settlements.', 'reporting.', 'documents.']), ['parties.customers.view', 'parties.customers.view_pii', 'parties.suppliers.view', 'parties.banks.view', 'parties.banks.create', 'parties.banks.edit']),
            'HR Officer' => $this->filterByPrefix($allPermissions, ['hr.', 'core.users.view', 'documents.']),
            'Quality and Safety Officer' => ['warehouse.stock.view', 'warehouse.counts.view', 'receiving.goods_receipts.view', 'fleet.vehicles.view', 'reporting.reports.view'],
            'Order Desk' => ['parties.customers.view', 'parties.customers.create', 'parties.customers.view_pii', 'catalog.products.view', 'sales.orders.view', 'sales.orders.create', 'sales.orders.edit', 'sales.invoices.view', 'sales.invoices.create', 'documents.prints.view'],
        ];

        foreach (self::ROLES as $roleName) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($rolePermissions[$roleName]);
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
