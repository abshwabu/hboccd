<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use App\Modules\Reporting\Filament\Pages\OwnerDashboardPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('owner dashboard aggregates sales vs previous period, cash, stock, receivables, empties, claims, approvals/deviations, and KPI tiles', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create();
    $roleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $roleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var OwnerDashboardContract $svc */
    $svc = app(OwnerDashboardContract::class);

    // Record KPI snapshots for 2026-06
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'count_accuracy', '99.4500', '99.0000', true);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'breakage_rate', '0.8000', '0.5000', false);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'fefo_compliance', '100.0000', '100.0000', true);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'grn_timeliness', '96.5000', '95.0000', true);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'empties_variance', '0.7500', '1.0000', false);

    $summary = $svc->summary($sha->id, '2026-06-01', '2026-06-30');

    expect($summary['date_from'])->toBe('2026-06-01');
    expect($summary['date_to'])->toBe('2026-06-30');
    expect($summary['previous_from'])->toBe('2026-05-02');
    expect($summary['previous_to'])->toBe('2026-05-31');
    expect($summary['cash_position']['total_etb'])->toBe('0.00');
    expect($summary['stock_value_etb'])->toBe('0.00');
    expect($summary['receivables']['total_etb'])->toBe('0.00');
    expect($summary['empties_exposure']['customer_cases'])->toBe(0);
    expect($summary['open_claims']['count'])->toBe(0);
    expect($summary['pending_approvals_and_exceptions']['pending_approvals'])->toBe(0);

    $tilesByKey = collect($summary['kpi_tiles'])->keyBy('metric_key');
    expect($tilesByKey['count_accuracy']['status'])->toBe('on_target');
    expect($tilesByKey['breakage_rate']['status'])->toBe('breach');
    expect($tilesByKey['fefo_compliance']['actual'])->toBe('100.00');
    expect($tilesByKey['empties_variance']['status'])->toBe('on_target');

    // Filament page access & dashboard property
    $this->actingAs($owner);
    expect(OwnerDashboardPage::canAccess())->toBeTrue();
    $page = new OwnerDashboardPage;
    $page->dateFrom = '2026-06-01';
    $page->dateTo = '2026-06-30';
    $page->consolidated = false;
    $pageData = $page->getDashboardProperty();
    expect($pageData['kpi_tiles'])->toHaveCount(5);
});

test('owner dashboard computes receivables and overdue balances from payment_allocations', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $invoiceId = DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'SHA-INV-0001',
        'branch_id' => $sha->id,
        'channel' => 'depot',
        'status' => 'posted',
        'net_due' => '10000.00',
        'due_date' => '2026-06-15',
        'posted_at' => '2026-06-01 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $paymentId = DB::table('payments')->insertGetId([
        'branch_id' => $sha->id,
        'payment_no' => 'SHA-PAY-0001',
        'invoice_id' => $invoiceId,
        'method' => 'cash',
        'amount' => '3500.00',
        'status' => 'confirmed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('payment_allocations')->insert([
        'branch_id' => $sha->id,
        'payment_id' => $paymentId,
        'invoice_id' => $invoiceId,
        'amount' => '3500.00',
        'allocated_at' => '2026-06-05 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var OwnerDashboardContract $svc */
    $svc = app(OwnerDashboardContract::class);
    $summary = $svc->summary($sha->id, '2026-06-01', '2026-06-30');

    expect($summary['receivables']['total_etb'])->toBe('6500.00');
    expect($summary['receivables']['overdue_etb'])->toBe('6500.00');
});

test('owner dashboard computes cash position from operational records and bank sub-accounts and values stock via price_components fallback', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    // 1. Operational cash payment (no GL journals posted yet)
    DB::table('payments')->insert([
        'branch_id' => $sha->id,
        'payment_no' => 'SHA-PAY-CASH-1',
        'method' => 'cash',
        'amount' => '12500.00',
        'status' => 'confirmed',
        'confirmed_at' => '2026-06-10 09:00:00',
        'created_at' => '2026-06-10 09:00:00',
        'updated_at' => '2026-06-10 09:00:00',
    ]);

    // 2. Bank statement credit + debit
    $bankId = DB::table('banks')->insertGetId([
        'code' => 'CBE',
        'name' => 'Commercial Bank of Ethiopia',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $bankAccountId = DB::table('bank_accounts')->insertGetId([
        'branch_id' => $sha->id,
        'bank_id' => $bankId,
        'account_name' => 'CBE Main',
        'account_no' => '1000123456',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('bank_statement_lines')->insert([
        [
            'branch_id' => $sha->id,
            'bank_account_id' => $bankAccountId,
            'statement_date' => '2026-06-10',
            'reference' => 'FT-001',
            'amount' => '50000.00',
            'credit' => '50000.00',
            'debit' => '0.00',
            'status' => 'unmatched',
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'branch_id' => $sha->id,
            'bank_account_id' => $bankAccountId,
            'statement_date' => '2026-06-12',
            'reference' => 'FT-002',
            'amount' => '-10000.00',
            'credit' => '0.00',
            'debit' => '10000.00',
            'status' => 'unmatched',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    // 3. Stock balance with no inventory_costs row -> should value via price_components
    $catId = DB::table('product_categories')->insertGetId([
        'name' => 'Carbonated Soft Drinks',
        'type' => 'full_goods',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $exciseId = DB::table('excise_classes')->insertGetId([
        'code' => 'soft_drink',
        'name' => 'Soft Drink',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $productId = DB::table('products')->insertGetId([
        'code' => 'COKE-300',
        'name' => 'Coca-Cola 300ml',
        'brand' => 'Coca-Cola',
        'category_id' => $catId,
        'pack_size' => '300ml x 24',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $exciseId,
        'shelf_life_days' => 180,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('price_components')->insert([
        'product_id' => $productId,
        'bottler_unit_price' => '480.0000',
        'service_charge_per_case' => '0.00',
        'effective_from' => '2026-01-01',
        'approved_by' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $zoneId = DB::table('zones')->insertGetId([
        'branch_id' => $sha->id,
        'code' => 'Z-MAIN',
        'name' => 'Main Zone',
        'type' => 'full_goods',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $locId = DB::table('locations')->insertGetId([
        'branch_id' => $sha->id,
        'zone_id' => $zoneId,
        'code' => 'LOC-1',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $batchId = DB::table('batches')->insertGetId([
        'product_id' => $productId,
        'batch_code' => 'B-001',
        'expiry_date' => '2027-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('stock_balances')->insert([
        'branch_id' => $sha->id,
        'product_id' => $productId,
        'batch_id' => $batchId,
        'location_id' => $locId,
        'status' => 'available',
        'quantity_units' => 240, // 10 cases * 24 units = 240 units @ 20 ETB/unit = 4,800.00 ETB
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var OwnerDashboardContract $svc */
    $svc = app(OwnerDashboardContract::class);
    $summary = $svc->summary($sha->id, '2026-06-01', '2026-06-30');

    expect($summary['cash_position']['cash_etb'])->toBe('12500.00');
    expect($summary['cash_position']['bank_etb'])->toBe('40000.00');
    expect($summary['cash_position']['total_etb'])->toBe('52500.00');
    expect($summary['stock_value_etb'])->toBe('4800.00');
});
