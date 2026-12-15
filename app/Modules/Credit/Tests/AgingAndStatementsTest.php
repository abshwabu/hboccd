<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\AgingStatementServiceContract;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Parties\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->finance = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-AGE-01',
        'name' => 'Hawassa Beverage Depot',
        'phone' => '+251911000111',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '200000.00',
        'terms_days' => 10,
        'created_by' => $this->gm->id,
    ]);
});

test('aging classifies open invoices into current, 1-30, 31-60, 61-90, and over 90 buckets with drill-down', function (): void {
    $asOf = CarbonImmutable::parse('2026-12-15', 'Africa/Addis_Ababa');

    // Terms = 10 days:
    // posted 5 days ago -> current (1,000)
    // posted 25 days ago -> 15 days overdue -> d1_30 (2,000)
    // posted 55 days ago -> 45 days overdue -> d31_60 (3,000)
    // posted 85 days ago -> 75 days overdue -> d61_90 (4,000)
    // posted 120 days ago -> 110 days overdue -> over_90 (5,000)
    $specs = [
        ['INV-AGE-1', 5, '1000.00'],
        ['INV-AGE-2', 25, '2000.00'],
        ['INV-AGE-3', 55, '3000.00'],
        ['INV-AGE-4', 85, '4000.00'],
        ['INV-AGE-5', 120, '5000.00'],
    ];

    foreach ($specs as [$no, $daysAgo, $amount]) {
        DB::table('sales_invoices')->insert([
            'invoice_no' => $no,
            'branch_id' => $this->sha->id,
            'customer_id' => $this->customer->id,
            'channel' => 'depot',
            'goods_pre_vat' => $amount,
            'vat_total' => '0.00',
            'goods_incl_vat' => $amount,
            'deposit_total' => '0.00',
            'empties_credit_total' => '0.00',
            'net_due' => $amount,
            'status' => 'posted',
            'posted_at' => $asOf->subDays($daysAgo),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @var AgingStatementServiceContract $service */
    $service = app(AgingStatementServiceContract::class);
    $aging = $service->aging($this->sha->id, $this->customer->id, $asOf);

    expect($aging['totals']['current'])->toBe('1000.00');
    expect($aging['totals']['d1_30'])->toBe('2000.00');
    expect($aging['totals']['d31_60'])->toBe('3000.00');
    expect($aging['totals']['d61_90'])->toBe('4000.00');
    expect($aging['totals']['over_90'])->toBe('5000.00');
    expect($aging['totals']['total'])->toBe('15000.00');
    expect($aging['customers'][0]['invoices'])->toHaveCount(5);

    // Scheduled reminders command notifies credit officer & optionally invokes SMS gateway
    Artisan::call('credit:send-reminders', ['--branch' => $this->sha->id, '--notify-customers' => true]);
    $res = $service->sendOverdueReminders($this->sha->id, $asOf, true);
    expect($res['overdue_customers'])->toBe(1);
    expect($res['officer_notifications'])->toBe(1);
    expect($res['sms_attempted'])->toBe(1);
});

test('customer statement includes invoices, receipts, cheques, and empties balance in cases and ETB', function (): void {
    $asOf = CarbonImmutable::parse('2026-12-15', 'Africa/Addis_Ababa');

    DB::table('sales_invoices')->insert([
        'invoice_no' => 'INV-STMT-1',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '10000.00',
        'vat_total' => '0.00',
        'goods_incl_vat' => '10000.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '10000.00',
        'status' => 'posted',
        'posted_at' => $asOf->subDays(3),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Record a cheque receipt
    app(CollectionServiceContract::class)->recordReceipt(
        $this->sha->id,
        $this->customer->id,
        'cheque',
        '4000.00',
        $this->finance,
        ['cheque_no' => 'CHQ-STMT-1', 'bank' => 'CBO', 'due_date' => '2026-12-20'],
    );

    // Issue 5 returnable cases to customer via EmptiesService
    app(EmptiesServiceContract::class)->issueWithSale(
        branchId: $this->sha->id,
        customerId: $this->customer->id,
        productLines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 5]],
        document: $this->customer,
        documentNo: 'INV-STMT-1',
        user: $this->finance,
    );

    /** @var AgingStatementServiceContract $service */
    $service = app(AgingStatementServiceContract::class);
    $stmt = $service->statement($this->sha->id, $this->customer->id, $asOf->subDays(30), $asOf);

    expect($stmt['invoices'])->toHaveCount(1);
    expect($stmt['receipts'])->toHaveCount(1);
    expect($stmt['cheques'])->toHaveCount(1);
    expect($stmt['total_outstanding_etb'])->toBe('6000.00');
    expect($stmt['empties_balance']['total_cases'])->toBe(5);
    expect($stmt['empties_balance']['total_value_etb'])->toBe('1950.00');
});
