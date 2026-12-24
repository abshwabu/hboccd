<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Database\Seeders\ExciseClassSeeder;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Comprehensive, idempotent full-platform test seeder for both official branches:
 * Shashemene (SHA) and Kofele (KOF).
 *
 * Run with: php artisan db:seed --class=FullPlatformDemoSeeder
 */
class FullPlatformDemoSeeder extends Seeder
{
    public const string DEFAULT_PASSWORD = 'Password123!';

    public function run(): void
    {
        // 1. All baseline reference seeders
        $this->call([
            BranchSeeder::class,
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            DocumentSequenceSeeder::class,
            ExciseClassSeeder::class,
            CatalogDemoSeeder::class,
            PartiesReferenceSeeder::class,
            ChecklistTemplateSeeder::class,
            WarehouseLayoutSeeder::class,
            ChartOfAccountsSeeder::class,
        ]);

        $branches = DB::table('branches')
            ->whereIn('code', ['SHA', 'KOF'])
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $allBranchIds = $branches->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $roleMap = DB::table('roles')->pluck('id', 'name')->map(static fn (mixed $id): int => (int) $id)->all();

        // 2. Global leadership users (access to both Shashemene & Kofele + Consolidated)
        $owner = $this->seedUser(
            email: 'owner@hboccd.com',
            username: 'owner',
            name: 'Haji Buno (Owner / GM)',
            phone: '+251911000001',
            roleId: $roleMap['Owner/General Manager'] ?? null,
            branchIds: $allBranchIds,
            globalRole: true,
        );

        $this->seedUser(
            email: 'admin@hboccd.com',
            username: 'admin',
            name: 'System Administrator',
            phone: '+251911000002',
            roleId: $roleMap['System Administrator'] ?? null,
            branchIds: $allBranchIds,
            globalRole: true,
        );

        // 3. Seed complete operational dataset for each branch (Shashemene & Kofele)
        foreach ($branches as $branchIndex => $branch) {
            $branchId = (int) $branch->id;
            $code = (string) $branch->code;
            $slug = strtolower($code);
            $branchName = (string) $branch->name;
            $phonePrefix = $code === 'SHA' ? '+251921' : '+251922';

            $branchUsers = $this->seedBranchUsers($branchId, $code, $slug, $branchName, $phonePrefix, $roleMap);
            $bankAccounts = $this->seedBankAccounts($branchId, $code, $branchName);
            $routes = $this->seedRoutesAndOutlets($branchId, $code, $branchName);
            $customers = $this->seedCustomers($branchId, $code, $branchName, $routes, $phonePrefix);
            $this->seedBatchesAndStock($branchId, $code);
            $this->seedPurchasingAndGateLogs($branchId, $code, $branchUsers, $owner);
            $this->seedSalesInvoices($branchId, $code, $customers, $branchUsers['cashier']);
            $this->seedFinanceEntries($branchId, $code, $bankAccounts, $branchUsers['finance'], $owner);
            $this->seedFleetData($branchId, $code, $branchName, $branchUsers['ops']);
            $this->seedHrData($branchId, $code, $branchName, $branchUsers, $owner);
            $this->seedKpiSnapshots($branchId, $branchIndex);
        }
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function seedUser(
        string $email,
        string $username,
        string $name,
        string $phone,
        ?int $roleId,
        array $branchIds,
        bool $globalRole = false,
    ): User {
        /** @var User $user */
        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'username' => $username,
                'name' => $name,
                'phone' => $phone,
                'password' => Hash::make(self::DEFAULT_PASSWORD),
                'is_active' => true,
            ],
        );

        foreach ($branchIds as $idx => $branchId) {
            DB::table('branch_user')->updateOrInsert(
                ['user_id' => $user->id, 'branch_id' => $branchId],
                [
                    'is_default' => $idx === 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        if ($roleId !== null) {
            if ($globalRole) {
                $exists = DB::table('role_assignments')
                    ->where('user_id', $user->id)
                    ->where('role_id', $roleId)
                    ->whereNull('branch_id')
                    ->exists();

                if (! $exists) {
                    DB::table('role_assignments')->insert([
                        'user_id' => $user->id,
                        'role_id' => $roleId,
                        'branch_id' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } else {
                foreach ($branchIds as $branchId) {
                    DB::table('role_assignments')->updateOrInsert(
                        [
                            'user_id' => $user->id,
                            'role_id' => $roleId,
                            'branch_id' => $branchId,
                        ],
                        ['created_at' => now(), 'updated_at' => now()],
                    );
                }
            }
        }

        return $user;
    }

    /**
     * @param  array<string, int>  $roleMap
     * @return array<string, User>
     */
    private function seedBranchUsers(
        int $branchId,
        string $code,
        string $slug,
        string $branchName,
        string $phonePrefix,
        array $roleMap,
    ): array {
        $specs = [
            'ops' => ['Operations Manager', "ops.{$slug}@hboccd.com", "ops_{$slug}", "{$branchName} Operations Manager", '000011'],
            'sales' => ['Sales Manager', "sales.{$slug}@hboccd.com", "sales_{$slug}", "{$branchName} Sales Manager", '000012'],
            'warehouse' => ['Warehouse Manager/Supervisor', "warehouse.{$slug}@hboccd.com", "warehouse_{$slug}", "{$branchName} Warehouse Supervisor", '000013'],
            'storekeeper' => ['Storekeeper', "storekeeper.{$slug}@hboccd.com", "storekeeper_{$slug}", "{$branchName} Storekeeper", '000014'],
            'cashier' => ['Cashier', "cashier.{$slug}@hboccd.com", "cashier_{$slug}", "{$branchName} Cashier", '000015'],
            'finance' => ['Finance/Accountant', "finance.{$slug}@hboccd.com", "finance_{$slug}", "{$branchName} Accountant", '000016'],
            'security' => ['Security Officer', "security.{$slug}@hboccd.com", "security_{$slug}", "{$branchName} Security Officer", '000017'],
            'salesman' => ['Salesman/Van driver', "salesman.{$slug}@hboccd.com", "salesman_{$slug}", "{$branchName} Van Salesman", '000018'],
            'hr' => ['HR Officer', "hr.{$slug}@hboccd.com", "hr_{$slug}", "{$branchName} HR Officer", '000019'],
            'orderdesk' => ['Order Desk', "orderdesk.{$slug}@hboccd.com", "orderdesk_{$slug}", "{$branchName} Order Desk", '000020'],
            'empties' => ['Empties Clerk', "empties.{$slug}@hboccd.com", "empties_{$slug}", "{$branchName} Empties Clerk", '000021'],
            'dispatcher' => ['Dispatcher', "dispatcher.{$slug}@hboccd.com", "dispatcher_{$slug}", "{$branchName} Dispatcher", '000022'],
        ];

        $users = [];
        foreach ($specs as $key => [$roleName, $email, $username, $name, $phoneSuffix]) {
            $users[$key] = $this->seedUser(
                email: $email,
                username: $username,
                name: $name,
                phone: $phonePrefix.$phoneSuffix,
                roleId: $roleMap[$roleName] ?? null,
                branchIds: [$branchId],
                globalRole: false,
            );
        }

        return $users;
    }

    /**
     * @return array{cbo_collection: int, cbo_payable: int, awash_collection: int}
     */
    private function seedBankAccounts(int $branchId, string $code, string $branchName): array
    {
        $cboId = (int) DB::table('banks')->where('code', 'CBO')->value('id');
        $awashId = (int) DB::table('banks')->where('code', 'AWASH')->value('id');
        $prefix = $code === 'SHA' ? '100010' : '100020';

        $accounts = [
            'cbo_collection' => [$cboId, "{$branchName} CBO Collection", "{$prefix}0001", 'collection'],
            'cbo_payable' => [$cboId, "{$branchName} CBO Bottler Payable", "{$prefix}0002", 'company'],
            'awash_collection' => [$awashId, "{$branchName} Awash Collection", "{$prefix}0003", 'collection'],
        ];

        $ids = [];
        foreach ($accounts as $key => [$bankId, $accountName, $accountNo, $type]) {
            DB::table('bank_accounts')->updateOrInsert(
                ['branch_id' => $branchId, 'account_no' => $accountNo],
                [
                    'bank_id' => $bankId,
                    'account_name' => $accountName,
                    'type' => $type,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            $ids[$key] = (int) DB::table('bank_accounts')
                ->where('branch_id', $branchId)
                ->where('account_no', $accountNo)
                ->value('id');
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function seedRoutesAndOutlets(int $branchId, string $code, string $branchName): array
    {
        $routeSpecs = $code === 'SHA'
            ? [
                ['SHA-RT-01', 'Shashemene Central Market'],
                ['SHA-RT-02', 'Hawassa Road Corridor'],
                ['SHA-RT-03', 'Arsi Negele Highway'],
            ]
            : [
                ['KOF-RT-01', 'Kofele Town Center'],
                ['KOF-RT-02', 'Kore & Rural Market'],
                ['KOF-RT-03', 'Dodola Road Corridor'],
            ];

        $routeIds = [];
        foreach ($routeSpecs as [$routeCode, $routeName]) {
            DB::table('routes')->updateOrInsert(
                ['branch_id' => $branchId, 'code' => $routeCode],
                [
                    'name' => $routeName,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            $routeIds[] = (int) DB::table('routes')
                ->where('branch_id', $branchId)
                ->where('code', $routeCode)
                ->value('id');
        }

        return $routeIds;
    }

    /**
     * @param  list<int>  $routeIds
     * @return list<int>
     */
    private function seedCustomers(int $branchId, string $code, string $branchName, array $routeIds, string $phonePrefix): array
    {
        $specs = [
            ["{$code}-CUST-001", "{$branchName} Grand Supermarket", '500000.00', 14, '100101', "LIC-{$code}-1001"],
            ["{$code}-CUST-002", "Rift Valley Hotel ({$branchName})", '350000.00', 14, '100102', "LIC-{$code}-1002"],
            ["{$code}-CUST-003", "Buno Beverage Wholesaler ({$branchName})", '750000.00', 21, '100103', "LIC-{$code}-1003"],
            ["{$code}-CUST-004", "Selam Cafe & Restaurant ({$branchName})", '120000.00', 7, '100104', "LIC-{$code}-1004"],
            ["{$code}-CUST-005", "Oromia Mini Mart ({$branchName})", '80000.00', 7, '100105', "LIC-{$code}-1005"],
        ];

        $customerIds = [];
        foreach ($specs as $idx => [$custCode, $custName, $creditLimit, $termsDays, $phoneSuffix, $licenseNo]) {
            DB::table('customers')->updateOrInsert(
                ['branch_id' => $branchId, 'code' => $custCode],
                [
                    'name' => $custName,
                    'type' => 'account',
                    'status' => 'active',
                    'phone' => $phonePrefix.$phoneSuffix,
                    'license_no' => $licenseNo,
                    'credit_limit' => $creditLimit,
                    'terms_days' => $termsDays,
                    'route_id' => $routeIds[$idx % count($routeIds)] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );

            $customerIds[] = (int) DB::table('customers')
                ->where('branch_id', $branchId)
                ->where('code', $custCode)
                ->value('id');
        }

        return $customerIds;
    }

    private function seedBatchesAndStock(int $branchId, string $code): void
    {
        $mainLocationId = (int) DB::table('locations')
            ->where('branch_id', $branchId)
            ->where('code', 'A-01-1')
            ->value('id');

        if ($mainLocationId <= 0) {
            return;
        }

        $products = DB::table('products')
            ->where('status', 'active')
            ->orderBy('id')
            ->get(['id', 'code', 'units_per_case']);

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $loadCode = "LOAD-{$code}-2026-01";

        foreach ($products as $idx => $product) {
            $productId = (int) $product->id;
            $upc = max(1, (int) $product->units_per_case);
            $cases = $code === 'SHA' ? (120 + ($idx * 15)) : (85 + ($idx * 10));

            DB::table('batches')->updateOrInsert(
                ['product_id' => $productId, 'batch_code' => $loadCode],
                [
                    'production_date' => $now->subDays(10)->toDateString(),
                    'expiry_date' => $now->addDays(170)->toDateString(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            $batchId = (int) DB::table('batches')
                ->where('product_id', $productId)
                ->where('batch_code', $loadCode)
                ->value('id');

            DB::table('stock_balances')->updateOrInsert(
                [
                    'branch_id' => $branchId,
                    'product_id' => $productId,
                    'batch_id' => $batchId,
                    'location_id' => $mainLocationId,
                    'status' => 'available',
                ],
                [
                    'quantity_units' => $cases * $upc,
                    'updated_at' => $now,
                ],
            );
        }
    }

    /**
     * @param  array<string, User>  $branchUsers
     */
    private function seedPurchasingAndGateLogs(int $branchId, string $code, array $branchUsers, User $owner): void
    {
        $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
        $plantId = (int) DB::table('supplier_plants')->where('code', 'SEB')->value('id');
        $products = DB::table('products')
            ->where('status', 'active')
            ->whereExists(static function ($q): void {
                $q->select(DB::raw(1))
                    ->from('price_components')
                    ->whereColumn('price_components.product_id', 'products.id')
                    ->whereNotNull('price_components.approved_by');
            })
            ->orderBy('id')
            ->limit(3)
            ->get(['id']);

        if ($supplierId <= 0 || $products->isEmpty()) {
            return;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $poNo = "PO-{$code}-DEMO-001";
        $loadNumber = "LOAD-{$code}-2026-02";

        DB::table('purchase_orders')->updateOrInsert(
            ['po_no' => $poNo],
            [
                'branch_id' => $branchId,
                'supplier_id' => $supplierId,
                'plant_id' => $plantId > 0 ? $plantId : null,
                'order_date' => $now->subDays(2)->toDateString(),
                'expected_date' => $now->toDateString(),
                'load_number' => $loadNumber,
                'status' => 'approved',
                'total_ex_vat' => '180000.00',
                'total_incl_vat' => '207000.00',
                'requires_gm_approval' => false,
                'prepared_by' => $branchUsers['ops']->id,
                'checked_by' => $branchUsers['sales']->id,
                'approved_by' => $owner->id,
                'approved_at' => $now->subDay(),
                'notes' => "Demo Coca-Cola replenishment order for {$code}.",
                'created_at' => $now->subDays(2),
                'updated_at' => $now->subDay(),
            ],
        );

        $poId = (int) DB::table('purchase_orders')->where('po_no', $poNo)->value('id');

        DB::table('purchase_order_lines')->where('purchase_order_id', $poId)->delete();
        foreach ($products as $p) {
            DB::table('purchase_order_lines')->insert([
                'purchase_order_id' => $poId,
                'product_id' => (int) $p->id,
                'qty_cases' => 100,
                'unit_price' => '600.0000',
                'line_total' => '60000.00',
                'created_at' => $now->subDays(2),
                'updated_at' => $now->subDays(2),
            ]);
        }

        $gateLogNo = "GL-{$code}-DEMO-001";
        DB::table('gate_logs')->updateOrInsert(
            ['gate_log_no' => $gateLogNo],
            [
                'branch_id' => $branchId,
                'arrived_at' => $now->subHours(3),
                'truck_plate' => $code === 'SHA' ? 'ET-3-77412' : 'ET-3-88219',
                'driver_name' => $code === 'SHA' ? 'Bekele Tadesse' : 'Chala Gemechu',
                'driver_id_number' => $code === 'SHA' ? 'DL-SHA-441' : 'DL-KOF-552',
                'load_number' => $loadNumber,
                'seal_number' => "SEAL-{$code}-901",
                'documents_received' => json_encode([
                    'delivery_note' => true,
                    'bottler_invoice' => true,
                    'waybill' => true,
                ], JSON_THROW_ON_ERROR),
                'po_id' => $poId,
                'status' => 'admitted',
                'admitted_at' => $now->subHours(2),
                'security_user_id' => $branchUsers['security']->id,
                'notes' => 'Bottler truck admitted and ready for offloading.',
                'created_at' => $now->subHours(3),
                'updated_at' => $now->subHours(2),
            ],
        );
    }

    /**
     * @param  list<int>  $customerIds
     */
    private function seedSalesInvoices(int $branchId, string $code, array $customerIds, User $cashier): void
    {
        if ($customerIds === []) {
            return;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $baseAmt = $code === 'SHA' ? 145000 : 92000;

        $invoiceSpecs = [
            ["INV-{$code}-CUR-01", 'depot', $baseAmt, $now->subDays(2), $now->addDays(12)],
            ["INV-{$code}-CUR-02", 'van', (int) ($baseAmt * 0.75), $now->subDay(), $now->addDays(13)],
            ["INV-{$code}-PREV-01", 'depot', (int) ($baseAmt * 0.85), $now->subDays(32), $now->subDays(10)],
            ["INV-{$code}-PREV-02", 'van', (int) ($baseAmt * 0.65), $now->subDays(31), $now->subDays(12)],
        ];

        foreach ($invoiceSpecs as $idx => [$invNo, $channel, $net, $postedAt, $dueDate]) {
            $preVat = number_format($net / 1.15, 2, '.', '');
            $vat = number_format($net - (float) $preVat, 2, '.', '');
            $inclVat = number_format($net, 2, '.', '');

            DB::table('sales_invoices')->updateOrInsert(
                ['invoice_no' => $invNo],
                [
                    'branch_id' => $branchId,
                    'customer_id' => $customerIds[$idx % count($customerIds)],
                    'channel' => $channel,
                    'fs_number' => $channel === 'depot' ? "FS-{$code}-90{$idx}" : null,
                    'status' => 'posted',
                    'goods_pre_vat' => $preVat,
                    'vat_total' => $vat,
                    'goods_incl_vat' => $inclVat,
                    'deposit_total' => '0.00',
                    'empties_credit_total' => '0.00',
                    'net_due' => $inclVat,
                    'due_date' => $dueDate->toDateString(),
                    'created_by' => $cashier->id,
                    'posted_at' => $postedAt,
                    'posted_by' => $cashier->id,
                    'created_at' => $postedAt,
                    'updated_at' => $postedAt,
                ],
            );
        }
    }

    /**
     * @param  array{cbo_collection: int, cbo_payable: int, awash_collection: int}  $bankAccounts
     */
    private function seedFinanceEntries(int $branchId, string $code, array $bankAccounts, User $finance, User $owner): void
    {
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $bankLines = [
            ["BNK-{$code}-001", $bankAccounts['cbo_collection'], $code === 'SHA' ? '320000.00' : '210000.00', 'Daily depot cash deposit'],
            ["BNK-{$code}-002", $bankAccounts['awash_collection'], $code === 'SHA' ? '145000.00' : '95000.00', 'Supermarket bank transfer collection'],
            ["BNK-{$code}-003", $bankAccounts['cbo_payable'], $code === 'SHA' ? '-180000.00' : '-110000.00', 'Bottler invoice settlement'],
        ];

        foreach ($bankLines as [$ref, $accountId, $amount, $desc]) {
            DB::table('bank_statement_lines')->updateOrInsert(
                ['branch_id' => $branchId, 'reference' => $ref],
                [
                    'bank_account_id' => $accountId,
                    'statement_date' => $now->subDay()->toDateString(),
                    'description' => $desc,
                    'amount' => $amount,
                    'status' => 'unmatched',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        $expenses = [
            ["EXP-{$code}-001", 'loading_unloading', '6070', 'petty_cash', '4500.00', 'Casual labor for bottler truck offloading'],
            ["EXP-{$code}-002", 'utilities', '6050', 'cash', '3200.00', 'Monthly warehouse electricity & water'],
            ["EXP-{$code}-003", 'transport', '6040', 'cash', '6800.00', 'Local route delivery support & tolls'],
        ];

        foreach ($expenses as [$expNo, $cat, $acctCode, $method, $amount, $desc]) {
            DB::table('operating_expenses')->updateOrInsert(
                ['expense_no' => $expNo],
                [
                    'branch_id' => $branchId,
                    'category' => $cat,
                    'account_code' => $acctCode,
                    'payment_method' => $method,
                    'amount' => $amount,
                    'description' => $desc,
                    'status' => 'approved',
                    'created_by' => $finance->id,
                    'approved_by' => $owner->id,
                    'approved_at' => $now->subDay(),
                    'created_at' => $now->subDays(2),
                    'updated_at' => $now->subDay(),
                ],
            );
        }
    }

    private function seedFleetData(int $branchId, string $code, string $branchName, User $opsUser): void
    {
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $vehicleSpecs = [
            ["ET-{$code}-101", 'van', 'Isuzu NPR Sales Van', 42500, $now->addDays(10)->toDateString()],
            ["ET-{$code}-102", 'truck', 'Sino Truck 10-Ton', 78200, $now->addMonths(7)->toDateString()],
            ["ET-{$code}-103", 'van', 'Isuzu FSR Route Van', 31800, $now->addMonths(9)->toDateString()],
        ];

        $vehicleIds = [];
        foreach ($vehicleSpecs as [$plate, $type, $model, $odometer, $insExpiry]) {
            DB::table('vehicles')->updateOrInsert(
                ['branch_id' => $branchId, 'plate' => $plate],
                [
                    'type' => $type,
                    'make_model' => $model,
                    'capacity_units' => 3600,
                    'capacity_kg' => '4500.00',
                    'weight_limit_kg' => '5000.00',
                    'odometer_km' => $odometer,
                    'insurance_expires_on' => $insExpiry,
                    'roadworthiness_expires_on' => $now->addMonths(8)->toDateString(),
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            $vehicleIds[] = (int) DB::table('vehicles')
                ->where('branch_id', $branchId)
                ->where('plate', $plate)
                ->value('id');
        }

        if ($vehicleIds === []) {
            return;
        }

        // Fuel log
        if (DB::table('fuel_logs')->where('branch_id', $branchId)->where('vehicle_id', $vehicleIds[0])->count() === 0) {
            DB::table('fuel_logs')->insert([
                'branch_id' => $branchId,
                'vehicle_id' => $vehicleIds[0],
                'date' => $now->subDays(2)->toDateString(),
                'litres' => '65.00',
                'unit_price' => '102.5000',
                'total' => '6662.50',
                'odometer_km' => 42500,
                'station' => "NOC {$branchName}",
                'entered_by' => $opsUser->id,
                'km_per_litre' => '6.20',
                'odometer_flag' => false,
                'abnormal_economy_flag' => false,
                'created_at' => $now->subDays(2),
                'updated_at' => $now->subDays(2),
            ]);
        }

        // Work Order
        DB::table('work_orders')->updateOrInsert(
            ['wo_no' => "WO-{$code}-DEMO-001"],
            [
                'branch_id' => $branchId,
                'vehicle_id' => $vehicleIds[1],
                'type' => 'preventive',
                'description' => '10,000 km scheduled oil, filter & brake service',
                'opened_by' => $opsUser->id,
                'status' => 'in_progress',
                'vendor' => "{$branchName} Heavy Auto Garage",
                'labour_cost' => '3500.00',
                'parts_cost' => '8200.00',
                'total_cost' => '11700.00',
                'downtime_hours' => '4.00',
                'created_at' => $now->subDay(),
                'updated_at' => $now,
            ],
        );

        // Incident
        if (DB::table('incidents')->where('branch_id', $branchId)->where('vehicle_id', $vehicleIds[0])->count() === 0) {
            DB::table('incidents')->insert([
                'branch_id' => $branchId,
                'vehicle_id' => $vehicleIds[0],
                'type' => 'breakdown',
                'occurred_at' => $now->subDays(3),
                'location' => "{$branchName} Main Road",
                'description' => 'Rear tyre puncture replaced on route.',
                'insurance_claim_status' => 'none',
                'estimated_loss' => '2400.00',
                'supervisor_id' => $opsUser->id,
                'created_at' => $now->subDays(3),
                'updated_at' => $now->subDays(3),
            ]);
        }
    }

    /**
     * @param  array<string, User>  $branchUsers
     */
    private function seedHrData(int $branchId, string $code, string $branchName, array $branchUsers, User $owner): void
    {
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $empSpecs = [
            ["EMP-{$code}-001", $branchUsers['ops']->name, 'Operations Manager', 'Operations', '28000.00', $branchUsers['ops']->id],
            ["EMP-{$code}-002", $branchUsers['cashier']->name, 'Depot Cashier', 'Finance', '14500.00', $branchUsers['cashier']->id],
            ["EMP-{$code}-003", $branchUsers['storekeeper']->name, 'Senior Storekeeper', 'Warehouse', '16000.00', $branchUsers['storekeeper']->id],
            ["EMP-{$code}-004", $branchUsers['salesman']->name, 'Van Salesman / Driver', 'Sales', '15500.00', $branchUsers['salesman']->id],
        ];

        $employeeIds = [];
        foreach ($empSpecs as [$empNo, $fullName, $position, $dept, $salary, $userId]) {
            DB::table('employees')->updateOrInsert(
                ['employee_no' => $empNo],
                [
                    'branch_id' => $branchId,
                    'full_name' => $fullName,
                    'position' => $position,
                    'department' => $dept,
                    'hire_date' => $now->subYears(2)->toDateString(),
                    'contract_type' => 'permanent',
                    'status' => 'active',
                    'user_id' => $userId,
                    'base_salary' => $salary,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            $employeeIds[] = (int) DB::table('employees')->where('employee_no', $empNo)->value('id');
        }

        // Leave type + 1 pending leave request
        DB::table('leave_types')->updateOrInsert(
            ['name' => 'Annual Leave'],
            [
                'paid' => true,
                'annual_days' => 16,
                'max_carry_over_days' => 5,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
        $leaveTypeId = (int) DB::table('leave_types')->where('name', 'Annual Leave')->value('id');

        if ($employeeIds !== [] && DB::table('leave_requests')->where('branch_id', $branchId)->where('employee_id', $employeeIds[2])->count() === 0) {
            DB::table('leave_requests')->insert([
                'branch_id' => $branchId,
                'employee_id' => $employeeIds[2],
                'leave_type_id' => $leaveTypeId,
                'start_date' => $now->addDays(5)->toDateString(),
                'end_date' => $now->addDays(7)->toDateString(),
                'days' => '3.00',
                'reason' => 'Family visit',
                'status' => 'pending',
                'requested_by' => $branchUsers['storekeeper']->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Recent Payroll Run
        $period = $now->subMonth()->format('Y-m');
        DB::table('payroll_runs')->updateOrInsert(
            ['branch_id' => $branchId, 'period' => $period],
            [
                'run_no' => "PR-{$code}-{$period}",
                'pay_date' => $now->subMonth()->endOfMonth()->toDateString(),
                'status' => 'posted',
                'proposed_by' => $branchUsers['hr']->id,
                'approved_by' => $owner->id,
                'approved_at' => $now->subMonth()->endOfMonth(),
                'posted_at' => $now->subMonth()->endOfMonth(),
                'created_at' => $now->subMonth()->endOfMonth(),
                'updated_at' => $now->subMonth()->endOfMonth(),
            ],
        );
    }

    private function seedKpiSnapshots(int $branchId, int $branchIndex): void
    {
        $period = CarbonImmutable::now('Africa/Addis_Ababa')->format('Y-m');
        $svc = app(OwnerDashboardContract::class);

        $svc->recordKpiSnapshot($branchId, $period, 'count_accuracy', $branchIndex === 0 ? '99.4000' : '99.1500', '99.0000', true);
        $svc->recordKpiSnapshot($branchId, $period, 'breakage_rate', $branchIndex === 0 ? '0.3500' : '0.6200', '0.5000', false);
        $svc->recordKpiSnapshot($branchId, $period, 'fefo_compliance', '100.0000', '100.0000', true);
        $svc->recordKpiSnapshot($branchId, $period, 'grn_timeliness', $branchIndex === 0 ? '96.8000' : '95.2000', '95.0000', true);
        $svc->recordKpiSnapshot($branchId, $period, 'empties_variance', $branchIndex === 0 ? '0.6500' : '0.8800', '1.0000', false);
    }
}
