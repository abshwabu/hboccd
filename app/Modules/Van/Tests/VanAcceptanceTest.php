<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Van\Contracts\VanSettlementServiceContract;
use App\Modules\Van\Contracts\VanTripServiceContract;
use App\Modules\Van\Events\CreditSaleDeclared;
use App\Modules\Van\Events\ShortageRecoveryRequested;
use App\Modules\Van\Events\TripSettled;
use App\Modules\Van\Models\ShortageRecovery;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripLoadLine;
use App\Modules\Van\Models\TripSettlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $vanRoleId = (int) DB::table('roles')->where('name', 'Salesman/Van driver')->value('id');
    $storeRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $dispRoleId = (int) DB::table('roles')->where('name', 'Dispatcher')->value('id');
    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->salesman = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->dispatcher = User::factory()->create();
    $this->supervisor = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->salesman->id, 'role_id' => $vanRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $storeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->dispatcher->id, 'role_id' => $dispRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->supervisor->id, 'role_id' => $opsRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->bottleItemId = (int) DB::table('returnable_items')->where('type', 'bottle')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    // Configure exact worked example prices & deposits:
    // Van price = 705.00 incl VAT (613.04 ex-VAT + 91.96 VAT = 705.00)
    $vanListId = (int) DB::table('price_lists')->where('channel', 'van')->value('id');
    DB::table('price_list_items')
        ->where('price_list_id', $vanListId)
        ->where('product_id', $this->cokeRgbId)
        ->update(['price_pre_vat' => '613.0435', 'approved_by' => $this->gm->id]);

    // Deposit = 750.00 per case (24 * 25.00 bottles = 600.00 + 1 * 150.00 crate = 750.00)
    DB::table('returnable_deposits')
        ->where('returnable_item_id', $this->bottleItemId)
        ->update(['deposit_amount' => '25.00']);
    DB::table('returnable_deposits')
        ->where('returnable_item_id', $this->crateItemId)
        ->update(['deposit_amount' => '150.00']);

    $this->routeId = (int) DB::table('routes')->insertGetId([
        'branch_id' => $this->sha->id,
        'code' => 'RT-SHA-ACC',
        'name' => 'Shashemene Acceptance Route',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-VAN-ACC',
        'name' => 'Kaleb Wholesale',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '200000.00',
        'terms_days' => 14,
        'created_by' => $this->gm->id,
    ]);
});

test('exact worked settlement example (Coke 300ml) matches every ETB figure, updates customer empties by +10 cases, and dispatches ShortageRecoveryRequested', function (): void {
    Event::fake([TripSettled::class, CreditSaleDeclared::class, ShortageRecoveryRequested::class]);

    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);
    $settings->set('tolerance_van_cash', '50.00', $this->sha->id, null, $this->gm->id);

    /** @var VanSettlementServiceContract $settlements */
    $settlements = app(VanSettlementServiceContract::class);
    /** @var EmptiesServiceContract $empties */
    $empties = app(EmptiesServiceContract::class);

    // Opening 100 cases (2400), top-up 20 cases (480), mid-day returns 0, breakage 2 cases (48), counted on return 15 cases (360) => sold 103 cases (2472)
    $trip = Trip::withoutGlobalScopes()->create([
        'trip_no' => 'VL-SHA-2026-000901',
        'branch_id' => $this->sha->id,
        'trip_type' => Trip::TYPE_VAN,
        'vehicle' => 'OR-3-VAN-99',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-15',
        'status' => Trip::STATUS_ON_ROUTE,
    ]);

    TripLoadLine::query()->create([
        'trip_id' => $trip->id,
        'product_id' => $this->cokeRgbId,
        'opening_units' => 2400,
        'topup_units' => 480,
        'midday_return_units' => 0,
        'breakage_units' => 48,
    ]);

    // Approved expenses = 500.00
    TripExpense::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'category' => 'fuel',
        'amount' => '500.00',
        'receipt_photo' => 'expenses/fuel-901.jpg',
        'within_cap' => true,
    ]);

    // Return count: 15 cases (360 units) full goods; 90 good empty cases (2160 bottles + 90 crates)
    $settlements->recordReturnCounts(
        $trip,
        [['product_id' => $this->cokeRgbId, 'counted_units' => 360]],
        [
            ['returnable_item_id' => $this->bottleItemId, 'condition' => 'good', 'counted_qty' => 2160],
            ['returnable_item_id' => $this->crateItemId, 'condition' => 'good', 'counted_qty' => 90],
        ],
        $this->storekeeper,
    );

    // One declared credit customer: 10 cases, no empties returned -> 7,050.00 + 7,500.00 = 14,550.00
    $decl = $settlements->declareCreditSale($trip->refresh(), [
        'customer_id' => $this->customer->id,
        'lines' => [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        'empties_returned_by_customer' => [],
        'supporting_invoice_no' => 'VAN-CR-901',
    ], $this->cashier);

    expect($decl->goods_value)->toBe('7050.00');
    expect($decl->deposit_value)->toBe('7500.00');
    expect($decl->net_amount)->toBe('14550.00');

    // Customer's empties balance rises by 10 cases
    $custBalance = $empties->balance($this->sha->id, $this->customer->id);
    expect($custBalance->cases[0]['complete_cases'])->toBe(10);

    // Expected math:
    // sales_value 72,615.00 + deposit_on_sold 77,250.00 - empties_credit 67,500.00
    // - declared_credit_net 14,550.00 + old-debt collections 2,000.00 - approved expenses 500.00 = 69,315.00
    $expected = $settlements->calculateExpected($trip->refresh(), '2000.00');
    expect($expected['sold_by_sku'][0]['sold_units'])->toBe(2472);
    expect($expected['sales_value'])->toBe('72615.00');
    expect($expected['deposit_on_sold'])->toBe('77250.00');
    expect($expected['empties_credit'])->toBe('67500.00');
    expect($expected['declared_credit_net'])->toBe('14550.00');
    expect($expected['approved_expenses'])->toBe('500.00');
    expect($expected['collections_of_old_debts'])->toBe('2000.00');
    expect($expected['expected_cash'])->toBe('69315.00');

    // Counted cash 69,215.00 => variance -100.00 -> supervisor co-signs -> ShortageRecovery + event
    $settlement = $settlements->settleAndSign(
        $trip->refresh(),
        [
            'counted_cash' => '69215.00',
            'counted_bank' => '0.00',
            'collections_of_old_debts' => '2000.00',
        ],
        $this->salesman,
        $this->storekeeper,
        $this->cashier,
        $this->supervisor,
    );

    expect($settlement->status)->toBe(TripSettlement::STATUS_POSTED);
    expect($settlement->variances['cash_variance'])->toBe('-100.00');
    expect($trip->refresh()->status)->toBe(Trip::STATUS_SIGNED);

    $recovery = ShortageRecovery::withoutGlobalScopes()->where('trip_settlement_id', $settlement->id)->first();
    expect($recovery)->not->toBeNull();
    expect($recovery->amount)->toBe('100.00');

    Event::assertDispatched(TripSettled::class);
    Event::assertDispatched(CreditSaleDeclared::class);
    Event::assertDispatched(ShortageRecoveryRequested::class);
});

test('unsigned previous trip blocks new trip, SoD Rule 8 blocks salesman signing as cashier, expense above cap flagged, and cash above limit raises alert', function (): void {
    /** @var VanTripServiceContract $van */
    $van = app(VanTripServiceContract::class);
    /** @var VanSettlementServiceContract $settlements */
    $settlements = app(VanSettlementServiceContract::class);
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);

    $settings->set('van_daily_expense_cap', '500.00', $this->sha->id, null, $this->gm->id);
    $settings->set('van_cash_limit', '20000.00', $this->sha->id, null, $this->gm->id);

    $trip = $van->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-55',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-15',
    ], [['product_id' => $this->cokeRgbId, 'qty_units' => 240]], $this->dispatcher);

    // Unsigned previous trip blocks starting a new trip for the same van
    expect(fn () => $van->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-55',
        'salesman_id' => $this->storekeeper->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-16',
    ], [['product_id' => $this->cokeRgbId, 'qty_units' => 240]], $this->dispatcher))
        ->toThrow(DomainException::class);

    // Expense above cap is flagged (within_cap = false)
    $exp = $van->recordExpense($trip, 'repair', '850.00', 'receipts/r1.jpg', $this->salesman);
    expect($exp->within_cap)->toBeFalse();

    // Cash above limit raises an alert
    $cashCheck = $van->checkCashHoldingLimit($trip, '35000.00', $this->salesman);
    expect($cashCheck['exceeded'])->toBeTrue();

    // Salesman cannot also sign as cashier (SoD Rule 8)
    $trip->forceFill(['status' => Trip::STATUS_COUNTED])->save();
    expect(fn () => $settlements->settleAndSign(
        $trip->refresh(),
        ['counted_cash' => '0.00', 'counted_bank' => '0.00'],
        $this->salesman,
        $this->storekeeper,
        $this->salesman,
    ))->toThrow(DomainException::class, 'SoD Rule 8');
});

test('offline sync applies duplicate return-count UUID once and rejects out-of-order commands with a clear reason', function (): void {
    $requestedTrip = Trip::withoutGlobalScopes()->create([
        'trip_no' => 'VL-SHA-2026-000902',
        'branch_id' => $this->sha->id,
        'trip_type' => Trip::TYPE_VAN,
        'vehicle' => 'OR-3-VAN-66',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-15',
        'status' => Trip::STATUS_REQUESTED,
    ]);

    TripLoadLine::query()->create([
        'trip_id' => $requestedTrip->id,
        'product_id' => $this->cokeRgbId,
        'opening_units' => 240,
    ]);

    Sanctum::actingAs($this->storekeeper);

    // Out-of-order return-count while trip is still requested -> rejected (422) with clear reason
    $this->postJson("/api/field/v1/van/trips/{$requestedTrip->id}/return-count", [
        'client_uuid' => Str::uuid()->toString(),
        'full_goods' => [['product_id' => $this->cokeRgbId, 'counted_units' => 24]],
        'empties' => [],
    ])->assertStatus(422)
        ->assertJsonFragment(['message' => 'Out-of-order command: cannot record return count while trip VL-SHA-2026-000902 is in status [requested].']);

    // Out-of-order sign before return count -> rejected (422) with clear reason
    $this->postJson("/api/field/v1/van/trips/{$requestedTrip->id}/sign", [
        'client_uuid' => Str::uuid()->toString(),
    ])->assertStatus(422);

    // Move trip to on_route, then send the exact same return-count UUID twice -> applied once, duplicate on retry
    $requestedTrip->forceFill(['status' => Trip::STATUS_ON_ROUTE])->save();
    $rcUuid = Str::uuid()->toString();
    $payload = [
        'client_uuid' => $rcUuid,
        'full_goods' => [['product_id' => $this->cokeRgbId, 'counted_units' => 24]],
        'empties' => [['returnable_item_id' => $this->crateItemId, 'condition' => 'good', 'counted_qty' => 9]],
    ];

    $this->postJson("/api/field/v1/van/trips/{$requestedTrip->id}/return-count", $payload)
        ->assertOk()
        ->assertJsonPath('data.status', 'applied');

    $this->postJson("/api/field/v1/van/trips/{$requestedTrip->id}/return-count", $payload)
        ->assertOk()
        ->assertJsonPath('data.status', 'duplicate');
});
