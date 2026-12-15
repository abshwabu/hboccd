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
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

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
    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->salesman = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->supervisor = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->salesman->id, 'role_id' => $vanRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $storeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->supervisor->id, 'role_id' => $opsRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->bottleItemId = (int) DB::table('returnable_items')->where('type', 'bottle')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    // Set the approved 'van' channel price list item for Coke 300ml to 626.0900 ex-VAT -> 93.91 VAT -> 720.00 ETB/case incl. VAT
    $vanListId = (int) DB::table('price_lists')->where('channel', 'van')->value('id');
    DB::table('price_list_items')
        ->where('price_list_id', $vanListId)
        ->where('product_id', $this->cokeRgbId)
        ->update(['price_pre_vat' => '626.0900', 'approved_by' => $this->gm->id]);

    $this->routeId = (int) DB::table('routes')->insertGetId([
        'branch_id' => $this->sha->id,
        'code' => 'RT-SHA-SET',
        'name' => 'Shashemene Settlement Route',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-VAN-01',
        'name' => 'Abebe Superstore',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '100000.00',
        'terms_days' => 14,
        'created_by' => $this->gm->id,
    ]);
});

function makeActiveTripForSettlement(object $ctx, string $tripNo = 'VL-SHA-2026-000101'): Trip
{
    $trip = Trip::withoutGlobalScopes()->create([
        'trip_no' => $tripNo,
        'branch_id' => $ctx->sha->id,
        'trip_type' => Trip::TYPE_VAN,
        'vehicle' => 'OR-3-VAN-77',
        'salesman_id' => $ctx->salesman->id,
        'route_id' => $ctx->routeId,
        'trip_date' => '2026-12-15',
        'status' => Trip::STATUS_ON_ROUTE,
    ]);

    TripLoadLine::query()->create([
        'trip_id' => $trip->id,
        'product_id' => $ctx->cokeRgbId,
        'opening_units' => 2400,       // 100 cases
        'topup_units' => 480,          // +20 cases
        'midday_return_units' => 240,  // -10 cases
        'breakage_units' => 48,        // -2 cases
        'counted_on_return_units' => null,
    ]);

    return $trip;
}

test('settlement derives sold qty, applies van price list, processes credit sale declaration, and computes exact expected cash and informational empties variance', function (): void {
    Event::fake([TripSettled::class, CreditSaleDeclared::class, ShortageRecoveryRequested::class]);

    /** @var VanSettlementServiceContract $settlements */
    $settlements = app(VanSettlementServiceContract::class);
    /** @var EmptiesServiceContract $empties */
    $empties = app(EmptiesServiceContract::class);

    $trip = makeActiveTripForSettlement($this);

    // Expenses: 300.00 within cap (included) + 1200.00 unapproved over cap (excluded)
    TripExpense::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'category' => 'fuel',
        'amount' => '300.00',
        'receipt_photo' => 'expenses/fuel-1.jpg',
        'within_cap' => true,
    ]);
    TripExpense::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'trip_id' => $trip->id,
        'category' => 'repair',
        'amount' => '1200.00',
        'receipt_photo' => 'expenses/repair-1.jpg',
        'within_cap' => false,
        'approved_by' => null,
    ]);

    // Storekeeper counts return full goods (192 units = 8 cases -> derived sold = 2400 units = 100 cases)
    // and empties: 80 good cases (1920 bottles + 80 crates), 3 foreign crates (0 credit), 12 broken bottles (0 credit)
    $settlements->recordReturnCounts(
        $trip,
        [['product_id' => $this->cokeRgbId, 'counted_units' => 192]],
        [
            ['returnable_item_id' => $this->bottleItemId, 'condition' => 'good', 'counted_qty' => 1920],
            ['returnable_item_id' => $this->crateItemId, 'condition' => 'good', 'counted_qty' => 80],
            ['returnable_item_id' => $this->crateItemId, 'condition' => 'foreign', 'counted_qty' => 3],
            ['returnable_item_id' => $this->bottleItemId, 'condition' => 'broken', 'counted_qty' => 12],
        ],
        $this->storekeeper,
    );

    // Cashier declares credit sale: 10 cases to Abebe Superstore, customer returned 4 good empty cases
    $decl = $settlements->declareCreditSale($trip->refresh(), [
        'customer_id' => $this->customer->id,
        'lines' => [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        'empties_returned_by_customer' => [['product_id' => $this->cokeRgbId, 'qty_good' => 4]],
        'supporting_invoice_no' => 'PAPER-VAN-009',
    ], $this->cashier);

    expect($decl->goods_value)->toBe('7200.00');
    expect($decl->deposit_value)->toBe('3900.00');
    expect($decl->empties_credit_value)->toBe('1560.00');
    expect($decl->net_amount)->toBe('9540.00');
    expect($decl->sales_invoice_id)->not->toBeNull();

    // Verify posted van_credit invoice in Module 09 & customer empties balance in Module 08 (+10 issued - 4 returned = +6 cases)
    $invRow = DB::table('sales_invoices')->where('id', $decl->sales_invoice_id)->first();
    expect($invRow->channel)->toBe('van_credit');
    expect($invRow->status)->toBe('posted');
    expect((string) BigDecimal::of((string) $invRow->net_due)->toScale(2))->toBe('9540.00');

    $custEmpties = $empties->balance($this->sha->id, $this->customer->id);
    expect($custEmpties->cases[0]['complete_cases'])->toBe(6);
    expect($custEmpties->totalValueEtb)->toBe('2340.00');

    Event::assertDispatched(CreditSaleDeclared::class);

    // Expected math:
    // sales_value = 100 * 720.00 = 72,000.00
    // deposit_on_sold = 100 * 390.00 = 39,000.00
    // empties_credit = 1920*10 + 80*150 = 31,200.00
    // declared_credit_net = 9,540.00
    // collections_of_old_debts = 5,000.00
    // approved_expenses = 300.00
    // expected_cash = 72000 + 39000 - 31200 - 9540 + 5000 - 300 = 74,960.00
    $expected = $settlements->calculateExpected($trip->refresh(), '5000.00');
    expect($expected['sales_value'])->toBe('72000.00');
    expect($expected['deposit_on_sold'])->toBe('39000.00');
    expect($expected['empties_credit'])->toBe('31200.00');
    expect($expected['declared_credit_net'])->toBe('9540.00');
    expect($expected['approved_expenses'])->toBe('300.00');
    expect($expected['expected_cash'])->toBe('74960.00');
    expect($expected['informational_empties']['expected_empties_cases'])->toBe('94.00');
    expect($expected['informational_empties']['counted_good_empties_cases'])->toBe(80);
    expect($expected['informational_empties']['empties_variance_cases'])->toBe('-14.00');

    // Exact cash match -> settles without supervisor, marks trip signed, and allows next trip
    $settlement = $settlements->settleAndSign(
        $trip->refresh(),
        [
            'counted_cash' => '74960.00',
            'counted_bank' => '0.00',
            'collections_of_old_debts' => '5000.00',
        ],
        $this->salesman,
        $this->storekeeper,
        $this->cashier,
    );

    expect($settlement->status)->toBe(TripSettlement::STATUS_POSTED);
    expect($settlement->variances['cash_variance'])->toBe('0.00');
    expect($trip->refresh()->status)->toBe(Trip::STATUS_SIGNED);

    Event::assertDispatched(TripSettled::class);
    Event::assertNotDispatched(ShortageRecoveryRequested::class);

    // Van can now start its next trip
    $nextTrip = app(VanTripServiceContract::class)->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-77',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-16',
    ], [['product_id' => $this->cokeRgbId, 'qty_units' => 240]], $this->supervisor);

    expect($nextTrip->status)->toBe(Trip::STATUS_REQUESTED);
});

test('SoD Rule 8 blocks salesman from signing as storekeeper, cashier, or supervisor', function (): void {
    /** @var VanSettlementServiceContract $settlements */
    $settlements = app(VanSettlementServiceContract::class);

    $trip = makeActiveTripForSettlement($this, 'VL-SHA-2026-000102');
    $settlements->recordReturnCounts(
        $trip,
        [['product_id' => $this->cokeRgbId, 'counted_units' => 192]],
        [],
        $this->storekeeper,
    );

    expect(fn () => $settlements->settleAndSign(
        $trip->refresh(),
        ['counted_cash' => '111000.00', 'counted_bank' => '0.00'],
        $this->salesman,
        $this->salesman, // violation
        $this->cashier,
    ))->toThrow(DomainException::class, 'SoD Rule 8');

    expect(fn () => $settlements->settleAndSign(
        $trip->refresh(),
        ['counted_cash' => '111000.00', 'counted_bank' => '0.00'],
        $this->salesman,
        $this->storekeeper,
        $this->salesman, // violation
    ))->toThrow(DomainException::class, 'SoD Rule 8');
});

test('cash shortage exceeding tolerance requires supervisor co-sign, creates shortage recovery, and dispatches ShortageRecoveryRequested', function (): void {
    Event::fake([TripSettled::class, ShortageRecoveryRequested::class]);

    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);
    $settings->set('tolerance_van_cash', '50.00', $this->sha->id, null, $this->gm->id);

    /** @var VanSettlementServiceContract $settlements */
    $settlements = app(VanSettlementServiceContract::class);

    $trip = makeActiveTripForSettlement($this, 'VL-SHA-2026-000103');
    $settlements->recordReturnCounts(
        $trip,
        [['product_id' => $this->cokeRgbId, 'counted_units' => 192]],
        [],
        $this->storekeeper,
    );

    // Expected cash = 100 * (720 + 390) = 111,000.00; counted = 110,500.00 -> shortage of 500.00 (> 50.00 tolerance)
    expect(fn () => $settlements->settleAndSign(
        $trip->refresh(),
        ['counted_cash' => '110500.00', 'counted_bank' => '0.00'],
        $this->salesman,
        $this->storekeeper,
        $this->cashier,
        null, // no supervisor
    ))->toThrow(DomainException::class, 'supervisor co-sign');

    $settlement = $settlements->settleAndSign(
        $trip->refresh(),
        ['counted_cash' => '110500.00', 'counted_bank' => '0.00'],
        $this->salesman,
        $this->storekeeper,
        $this->cashier,
        $this->supervisor,
    );

    expect($settlement->variances['cash_variance'])->toBe('-500.00');
    expect($settlement->signoffs['supervisor_id'])->toBe($this->supervisor->id);

    $recovery = ShortageRecovery::withoutGlobalScopes()->where('trip_settlement_id', $settlement->id)->first();
    expect($recovery)->not->toBeNull();
    expect($recovery->amount)->toBe('500.00');
    expect($recovery->policy)->toBe('recover_from_salesman');

    Event::assertDispatched(ShortageRecoveryRequested::class);
    Event::assertDispatched(TripSettled::class);
});

test('cash surplus exceeding tolerance opens a Module 07 Investigation', function (): void {
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);
    $settings->set('tolerance_van_cash', '50.00', $this->sha->id, null, $this->gm->id);

    /** @var VanSettlementServiceContract $settlements */
    $settlements = app(VanSettlementServiceContract::class);

    $trip = makeActiveTripForSettlement($this, 'VL-SHA-2026-000104');
    $settlements->recordReturnCounts(
        $trip,
        [['product_id' => $this->cokeRgbId, 'counted_units' => 192]],
        [],
        $this->storekeeper,
    );

    // Expected = 111,000.00; counted = 111,400.00 -> surplus of +400.00
    $settlement = $settlements->settleAndSign(
        $trip->refresh(),
        ['counted_cash' => '111400.00', 'counted_bank' => '0.00'],
        $this->salesman,
        $this->storekeeper,
        $this->cashier,
        $this->supervisor,
    );

    expect($settlement->variances['cash_variance'])->toBe('400.00');
    expect(DB::table('investigations')
        ->where('source_type', $settlement->getMorphClass())
        ->where('source_id', $settlement->id)
        ->exists())->toBeTrue();
    expect(ShortageRecovery::withoutGlobalScopes()->where('trip_settlement_id', $settlement->id)->exists())->toBeFalse();
});
