<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Credit\Contracts\PrepaidLedgerServiceContract;
use App\Modules\Credit\Models\Cheque;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Contracts\CollectorGuard;
use App\Modules\Sales\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->cashier = User::factory()->create();
    $this->finance = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-COL-01',
        'name' => 'Bekele Distributors',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '100000.00',
        'terms_days' => 14,
        'credit_blocked_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDay(),
        'created_by' => $this->gm->id,
    ]);

    $bankId = (int) DB::table('banks')->value('id');
    $this->bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'Shashemene Collections',
        'account_no' => '1000999888',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

test('cash receipt allocates to oldest open invoices first, manual allocation requires a reason, and bank receipt waits for Finance confirmation', function (): void {
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);

    $inv1 = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-SHA-2026-001001',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '10000.00',
        'vat_total' => '1500.00',
        'goods_incl_vat' => '11500.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '11500.00',
        'status' => 'posted',
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(25),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $inv2 = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-SHA-2026-001002',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '5000.00',
        'vat_total' => '750.00',
        'goods_incl_vat' => '5750.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '5750.00',
        'status' => 'posted',
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(5),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Manual allocation without reason is rejected
    expect(fn () => $collections->recordReceipt(
        $this->sha->id,
        $this->customer->id,
        'cash',
        '5000.00',
        $this->cashier,
        ['manual_allocations' => [['invoice_id' => $inv2, 'amount' => '5000.00']]],
    ))->toThrow(DomainException::class, 'allocation_reason');

    // Cash receipt of 13,000.00 allocates 11,500.00 to oldest (inv1) and 1,500.00 to inv2, and unblocks customer
    $res = $collections->recordReceipt($this->sha->id, $this->customer->id, 'cash', '13000.00', $this->cashier);
    expect($res['status'])->toBe('confirmed');
    expect($res['allocated_total'])->toBe('13000.00');
    expect($res['allocations'][0])->toBe(['invoice_id' => $inv1, 'amount' => '11500.00']);
    expect($res['allocations'][1])->toBe(['invoice_id' => $inv2, 'amount' => '1500.00']);
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->toBeNull();

    // Bank receipt starts unconfirmed with 0 allocated until Finance confirms
    $bankRes = $collections->recordReceipt(
        $this->sha->id,
        $this->customer->id,
        'bank',
        '4250.00',
        $this->cashier,
        ['bank_account_id' => $this->bankAccountId, 'transaction_ref' => 'TXN-CBO-991'],
    );
    expect($bankRes['status'])->toBe('unconfirmed');
    expect($bankRes['allocated_total'])->toBe('0.00');

    $confirmed = $collections->confirmBankReceipt($bankRes['payment_id'], $this->finance);
    expect($confirmed['status'])->toBe('confirmed');
    expect($confirmed['allocated_total'])->toBe('4250.00');
    expect($confirmed['allocations'][0])->toBe(['invoice_id' => $inv2, 'amount' => '4250.00']);
});

test('cheque register tracks lifecycle and bounced cheque reverses allocation, recreates debt, and blocks customer', function (): void {
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);

    $invId = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-SHA-2026-001003',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '10000.00',
        'vat_total' => '1500.00',
        'goods_incl_vat' => '11500.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '11500.00',
        'status' => 'posted',
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(2),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $res = $collections->recordReceipt(
        $this->sha->id,
        $this->customer->id,
        'cheque',
        '11500.00',
        $this->cashier,
        [
            'cheque_no' => 'CHQ-88441',
            'bank' => 'Awash Bank',
            'due_date' => '2026-12-20',
        ],
    );

    /** @var Cheque $cheque */
    $cheque = Cheque::withoutGlobalScopes()->findOrFail($res['cheque_id']);
    expect($cheque->status)->toBe(Cheque::STATUS_RECEIVED);
    expect(DB::table('payment_allocations')->where('invoice_id', $invId)->count())->toBe(1);

    $cheque = $collections->depositCheque($cheque, $this->finance);
    expect($cheque->status)->toBe(Cheque::STATUS_DEPOSITED);

    // Bounce cheque -> reverses allocation, marks payment reversed, blocks customer
    $bounced = $collections->bounceCheque($cheque, 'Insufficient funds', $this->finance, blockCustomer: true);
    expect($bounced->status)->toBe(Cheque::STATUS_BOUNCED);
    expect(DB::table('payment_allocations')->where('invoice_id', $invId)->count())->toBe(0);
    expect(DB::table('payments')->where('id', $res['payment_id'])->value('status'))->toBe('reversed');
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->not->toBeNull();
});

test('prepaid ledger tracks running balance and cannot go negative, and CollectorGuard enforces named collectors + ID check', function (): void {
    /** @var PrepaidLedgerServiceContract $prepaid */
    $prepaid = app(PrepaidLedgerServiceContract::class);
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);

    $e1 = $prepaid->deposit($this->sha->id, $this->customer->id, '25000.00', 'prepaid_deposit', null, 'PRE-001', $this->cashier);
    expect($e1->running_balance)->toBe('25000.00');

    $e2 = $prepaid->draw($this->sha->id, $this->customer->id, '10000.00', 'sales_invoice', 1, 'INV-001', $this->cashier);
    expect($e2->running_balance)->toBe('15000.00');
    expect($prepaid->balance($this->sha->id, $this->customer->id))->toBe('15000.00');

    // Cannot go negative
    expect(fn () => $prepaid->draw($this->sha->id, $this->customer->id, '20000.00', 'sales_invoice', 2, 'INV-002', $this->cashier))
        ->toThrow(DomainException::class, 'Insufficient prepaid balance');

    // Authorised collectors list + CollectorGuard
    DB::table('authorised_collectors')->insert([
        'customer_id' => $this->customer->id,
        'name' => 'Dawit Tesfaye',
        'id_number' => 'ID-998877',
        'phone' => '+251911223344',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $list = $collections->activeCollectors($this->customer->id);
    expect($list)->toHaveCount(1);
    expect($list[0]['name'])->toBe('Dawit Tesfaye');

    $order = new SalesOrder;
    $order->customer_id = $this->customer->id;

    /** @var CollectorGuard $guard */
    $guard = app(CollectorGuard::class);
    // Missing ID check tick -> blocked
    expect(fn () => $guard->assertAuthorised($order, 'Dawit Tesfaye', 'ID-998877', false))
        ->toThrow(DomainException::class, 'ID check');
    // Valid named collector + ID check tick -> passes
    $guard->assertAuthorised($order, 'Dawit Tesfaye', 'ID-998877', true);
    expect(true)->toBeTrue();
});
