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
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Contracts\CustomerReturnServiceContract;
use App\Modules\Credit\Contracts\PromotionEngineContract;
use App\Modules\Credit\Models\Cheque;
use App\Modules\Credit\Models\CustomerReturn;
use App\Modules\Credit\Models\Promotion;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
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
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $storeRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $qaRoleId = (int) DB::table('roles')->where('name', 'Quality and Safety Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->orderDesk = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->finance = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->qa = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->orderDesk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $storeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->qa->id, 'role_id' => $qaRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->batchId = (int) DB::table('batches')->insertGetId([
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'B-CR-ACC-01',
        'production_date' => '2026-10-01',
        'expiry_date' => '2027-06-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $returnsZoneId = (int) DB::table('zones')->where('branch_id', $this->sha->id)->where('type', 'returns')->value('id');
    $this->returnsLocId = (int) DB::table('locations')->where('branch_id', $this->sha->id)->where('zone_id', $returnsZoneId)->value('id');

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-ACC-12',
        'name' => 'Adama Beverages',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '10000.00',
        'terms_days' => 10,
        'created_by' => $this->gm->id,
    ]);
});

test('credit exposure, overdue auto-block + payment unblock, single-use exception, and limit-change SoD', function (): void {
    /** @var CreditPolicyContract $policy */
    $policy = app(CreditPolicyContract::class);
    /** @var CreditControlServiceContract $control */
    $control = app(CreditControlServiceContract::class);
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);
    /** @var CustomerAccountServiceContract $accounts */
    $accounts = app(CustomerAccountServiceContract::class);

    $now = CarbonImmutable::now('Africa/Addis_Ababa');

    // Proposer cannot approve a limit change
    $change = $accounts->proposeTermChange($this->customer, $this->gm, '25000.00', 14, null, $now, 'Growth');
    expect(fn () => $accounts->approveTermChange($change, $this->gm))->toThrow(Exception::class);

    // Seed an overdue invoice of 4,000.00 (15 days ago > 10-day terms)
    DB::table('sales_invoices')->insert([
        'invoice_no' => 'INV-ACC-001',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '4000.00',
        'vat_total' => '0.00',
        'goods_incl_vat' => '4000.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '4000.00',
        'status' => 'posted',
        'posted_at' => $now->subDays(15),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Overdue blocks immediately
    expect($policy->check($this->sha->id, $this->customer->id, '1000.00', $now)->allowed)->toBeFalse();
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->not->toBeNull();

    // Payment clears the block
    $collections->recordReceipt($this->sha->id, $this->customer->id, 'cash', '4000.00', $this->cashier);
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->toBeNull();

    // Exposure test: limit 10,000 -> 12,000 blocked
    expect($policy->check($this->sha->id, $this->customer->id, '12000.00', $now)->allowed)->toBeFalse();

    // Single-use exception allows once, then blocks again
    $ex = $control->requestException($this->sha->id, $this->customer->id, null, 'One-time', $now->addHours(4), $this->orderDesk, true);
    $control->approveException($ex, $this->gm);
    expect($policy->check($this->sha->id, $this->customer->id, '12000.00', $now)->allowed)->toBeTrue();
    expect($policy->check($this->sha->id, $this->customer->id, '12000.00', $now)->allowed)->toBeFalse();
});

test('allocation pays 3,000 oldest invoice fully and 4,000 second invoice partly (2,000 paid, 2,000 remaining), and bounced cheque restores debt and blocks', function (): void {
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);
    /** @var AgingStatementServiceContract $aging */
    $aging = app(AgingStatementServiceContract::class);

    $now = CarbonImmutable::now('Africa/Addis_Ababa');

    $inv1 = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-ALLOC-1',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '3000.00',
        'vat_total' => '0.00',
        'goods_incl_vat' => '3000.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '3000.00',
        'status' => 'posted',
        'posted_at' => $now->subDays(20),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $inv2 = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-ALLOC-2',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '4000.00',
        'vat_total' => '0.00',
        'goods_incl_vat' => '4000.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '4000.00',
        'status' => 'posted',
        'posted_at' => $now->subDays(15),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Cheque of 5,000 pays inv1 (3,000) fully and inv2 (2,000) partly, leaving 2,000 remaining
    $res = $collections->recordReceipt($this->sha->id, $this->customer->id, 'cheque', '5000.00', $this->cashier, [
        'cheque_no' => 'CHQ-ACC-5000',
        'bank' => 'CBO',
        'due_date' => $now->addDays(3)->toDateString(),
    ]);
    expect($res['allocations'])->toBe([
        ['invoice_id' => $inv1, 'amount' => '3000.00'],
        ['invoice_id' => $inv2, 'amount' => '2000.00'],
    ]);
    expect($aging->aging($this->sha->id, $this->customer->id, $now)['totals']['total'])->toBe('2000.00');

    // Bounced cheque restores full 7,000 debt and blocks customer
    /** @var Cheque $cheque */
    $cheque = Cheque::withoutGlobalScopes()->findOrFail($res['cheque_id']);
    $collections->bounceCheque($cheque, 'NSF', $this->finance, true);
    expect($aging->aging($this->sha->id, $this->customer->id, $now)['totals']['total'])->toBe('7000.00');
    expect(DB::table('customers')->where('id', $this->customer->id)->value('credit_blocked_at'))->not->toBeNull();
});

test('aging buckets sort 10, 40, 75, and 100 days overdue correctly', function (): void {
    $asOf = CarbonImmutable::parse('2026-12-15', 'Africa/Addis_Ababa');
    // Customer terms_days = 10 -> posted_at = asOf - (10 + daysOverdue)
    foreach ([['A1', 10, '100.00'], ['A2', 40, '200.00'], ['A3', 75, '300.00'], ['A4', 100, '400.00']] as [$no, $overdue, $amt]) {
        DB::table('sales_invoices')->insert([
            'invoice_no' => $no,
            'branch_id' => $this->sha->id,
            'customer_id' => $this->customer->id,
            'channel' => 'depot',
            'goods_pre_vat' => $amt,
            'vat_total' => '0.00',
            'goods_incl_vat' => $amt,
            'deposit_total' => '0.00',
            'empties_credit_total' => '0.00',
            'net_due' => $amt,
            'status' => 'posted',
            'posted_at' => $asOf->subDays(10 + $overdue),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $aging = app(AgingStatementServiceContract::class)->aging($this->sha->id, $this->customer->id, $asOf);
    expect($aging['totals']['d1_30'])->toBe('100.00');
    expect($aging['totals']['d31_60'])->toBe('200.00');
    expect($aging['totals']['d61_90'])->toBe('300.00');
    expect($aging['totals']['over_90'])->toBe('400.00');
});

test('returns accept at 47h, reject at 49h, and issue credit note only after quarantine decision; promotions apply buy-10-get-1 once per 10 and never stack', function (): void {
    /** @var CustomerReturnServiceContract $returns */
    $returns = app(CustomerReturnServiceContract::class);
    $now = CarbonImmutable::now('Africa/Addis_Ababa');

    $invoiceId = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-RET-48H',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => 'depot',
        'goods_pre_vat' => '1000.00',
        'vat_total' => '0.00',
        'goods_incl_vat' => '1000.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '1000.00',
        'status' => 'posted',
        'posted_at' => $now,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 49h rejected
    expect(fn () => $returns->requestReturn(
        $this->sha->id,
        $this->customer->id,
        $invoiceId,
        CustomerReturn::REASON_DELIVERY_ERROR,
        ['evidence/e1.jpg'],
        [['product_id' => $this->cokeRgbId, 'batch_id' => $this->batchId, 'qty_units' => 24, 'line_credit_etb' => '500.00']],
        $this->orderDesk,
        $now->addHours(49),
    ))->toThrow(DomainException::class, 'window expired');

    // 47h accepted -> approved -> quarantined -> blocked before QA -> credited after QA
    $ret = $returns->requestReturn(
        $this->sha->id,
        $this->customer->id,
        $invoiceId,
        CustomerReturn::REASON_DELIVERY_ERROR,
        ['evidence/e2.jpg'],
        [['product_id' => $this->cokeRgbId, 'batch_id' => $this->batchId, 'qty_units' => 24, 'line_credit_etb' => '500.00']],
        $this->orderDesk,
        $now->addHours(47),
    );
    $ret = $returns->approveReturn($ret, $this->gm);
    $ret = $returns->receiveIntoQuarantine($ret, $this->returnsLocId, $this->storekeeper);

    expect(fn () => $returns->issueCreditNote($ret, $this->finance))->toThrow(DomainException::class);

    $ret = $returns->recordQualityDecision($ret, 'restock', $this->qa);
    $ret = $returns->issueCreditNote($ret, $this->finance, 'invoice_balance');
    expect($ret->status)->toBe(CustomerReturn::STATUS_CREDITED);

    // Promotions: Buy 10 Get 1 Free (25 cases -> 2 free cases = 1200 benefit) vs 5% discount (25*600*5% = 750) -> non-stacking, free cases wins
    Promotion::query()->create([
        'branch_id' => $this->sha->id,
        'name' => '5% Off',
        'starts_at' => $now->subDay(),
        'ends_at' => $now->addDays(10),
        'rule_type' => Promotion::RULE_PERCENT_DISCOUNT,
        'params' => ['percent' => '5'],
        'product_scope' => [$this->cokeRgbId],
        'stackable' => false,
        'status' => Promotion::STATUS_ACTIVE,
    ]);
    Promotion::query()->create([
        'branch_id' => $this->sha->id,
        'name' => 'Buy 10 Get 1 Free',
        'starts_at' => $now->subDay(),
        'ends_at' => $now->addDays(10),
        'rule_type' => Promotion::RULE_FREE_CASES,
        'params' => ['buy_cases' => 10, 'free_cases' => 1],
        'product_scope' => [$this->cokeRgbId],
        'stackable' => false,
        'status' => Promotion::STATUS_ACTIVE,
    ]);

    $eval = app(PromotionEngineContract::class)->evaluateLines($this->sha->id, $this->customer->id, [
        ['product_id' => $this->cokeRgbId, 'qty_cases' => 25, 'price_pre_vat' => '600.0000'],
    ], $now);

    expect($eval['line_results'][0]['promotion_name'])->toBe('Buy 10 Get 1 Free');
    expect($eval['line_results'][0]['free_cases'])->toBe(2);
    expect($eval['line_results'][0]['total_discount_pre_vat'])->toBe('0.00'); // does NOT stack with 5%
});
