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
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Van\Contracts\LoadSuggesterContract;
use App\Modules\Van\Contracts\VanTripServiceContract;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripFieldNote;
use App\Modules\Van\Models\TripIncident;
use App\Modules\Van\Models\TripLoadLine;
use App\Modules\Warehouse\Events\VanLoadReleased;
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
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $vanRoleId = (int) DB::table('roles')->where('name', 'Salesman/Van driver')->value('id');
    $dispRoleId = (int) DB::table('roles')->where('name', 'Dispatcher')->value('id');
    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->salesman = User::factory()->create();
    $this->backupSalesman = User::factory()->create();
    $this->dispatcher = User::factory()->create();
    $this->opsManager = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->salesman->id, 'role_id' => $vanRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->backupSalesman->id, 'role_id' => $vanRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->dispatcher->id, 'role_id' => $dispRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->opsManager->id, 'role_id' => $opsRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    $this->routeId = (int) (DB::table('routes')->where('branch_id', $this->sha->id)->value('id') ?: DB::table('routes')->insertGetId([
        'branch_id' => $this->sha->id,
        'code' => 'RT-SHA-01',
        'name' => 'Shashemene South Route',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]));

    $bankId = (int) DB::table('banks')->value('id');
    $this->bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'Shashemene Van Deposits',
        'account_no' => '1000555666',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

test('LoadSuggester averages past signed trips by route and weekday, unsigned previous trip blocks new trip, and VanLoadReleased populates opening stock', function (): void {
    /** @var LoadSuggesterContract $suggester */
    $suggester = app(LoadSuggesterContract::class);
    /** @var VanTripServiceContract $van */
    $van = app(VanTripServiceContract::class);

    // Seed two past Tuesday signed trips on this route: 40 cases sold and 60 cases sold -> avg 50 cases
    foreach (['2026-12-01' => 960, '2026-12-08' => 1440] as $date => $soldUnits) {
        $past = Trip::withoutGlobalScopes()->create([
            'trip_no' => 'VL-PAST-'.$date,
            'branch_id' => $this->sha->id,
            'trip_type' => Trip::TYPE_VAN,
            'vehicle' => 'OR-3-VAN-10',
            'salesman_id' => $this->salesman->id,
            'route_id' => $this->routeId,
            'trip_date' => $date,
            'status' => Trip::STATUS_SIGNED,
        ]);
        TripLoadLine::query()->create([
            'trip_id' => $past->id,
            'product_id' => $this->cokeRgbId,
            'opening_units' => $soldUnits,
            'counted_on_return_units' => 0,
        ]);
    }

    // Morning check-in on Tuesday 2026-12-15 suggests 50 cases
    $briefing = $van->morningCheckIn($this->sha->id, $this->routeId, $this->salesman, '2026-12-15');
    expect($briefing['read_only'])->toBeTrue();
    expect($briefing['suggested_load'][0]['avg_sold_cases'])->toBe(50);

    // Request trip for OR-3-VAN-10
    $trip = $van->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-10',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-15',
    ], [['product_id' => $this->cokeRgbId, 'qty_units' => 1200]], $this->dispatcher);

    // Second trip for same vehicle is BLOCKED until first trip is signed
    expect(fn () => $van->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-10',
        'salesman_id' => $this->backupSalesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-15',
    ], [['product_id' => $this->cokeRgbId, 'qty_units' => 240]], $this->dispatcher))->toThrow(DomainException::class);

    // Fire VanLoadReleased from Module 10 -> listener updates opening_units, opening_qty, and sets status = on_route
    VanLoadReleased::dispatch(
        $this->sha->id,
        77,
        'DSP-SHA-2026-000077',
        12,
        $trip->id,
        'OR-3-VAN-10',
        $this->salesman->name,
        'RT-SHA-01',
        [['product_id' => $this->cokeRgbId, 'batch_id' => 1, 'qty_units' => 1440]],
        [['returnable_item_id' => $this->crateItemId, 'qty' => 12]],
        $this->dispatcher->id,
    );

    $trip->refresh()->load(['loadLines', 'emptiesLines']);
    expect($trip->status)->toBe(Trip::STATUS_ON_ROUTE);
    expect($trip->dispatch_sheet_id)->toBe(77);
    expect($trip->loadLines->firstOrFail()->opening_units)->toBe(1440);
    expect($trip->emptiesLines->firstOrFail()->opening_qty)->toBe(12);
});

test('topups, midday returns, backup van transfer, breakages, expenses cap, cash limit banking, incidents, and field notes work cleanly', function (): void {
    /** @var VanTripServiceContract $van */
    $van = app(VanTripServiceContract::class);
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);

    $settings->set('van_daily_expense_cap', '1000', $this->sha->id, null, $this->gm->id);
    $settings->set('van_cash_limit', '20000', $this->sha->id, null, $this->gm->id);

    $trip = $van->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-20',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
    ], [['product_id' => $this->cokeRgbId, 'qty_units' => 1200]], $this->dispatcher);

    // Top-up + midday return
    $van->recordTopupTransfer($trip, [['product_id' => $this->cokeRgbId, 'qty_units' => 240]], $this->dispatcher);
    $van->recordMiddayReturn($trip, [['product_id' => $this->cokeRgbId, 'qty_units' => 48]], $this->dispatcher);

    $line = $trip->loadLines()->where('product_id', $this->cokeRgbId)->firstOrFail();
    expect($line->topup_units)->toBe(240);
    expect($line->midday_return_units)->toBe(48);

    // Breakage requires photo & increments breakage_units
    expect(fn () => $van->recordBreakage($trip, $this->cokeRgbId, 12, 'Dropped', '', $this->salesman))
        ->toThrow(InvalidArgumentException::class);
    $van->recordBreakage($trip, $this->cokeRgbId, 12, 'Dropped crate', 'photos/brk1.jpg', $this->salesman);
    expect($line->refresh()->breakage_units)->toBe(12);

    // Expense over cap sets within_cap = false & notifies
    $exp1 = $van->recordExpense($trip, 'fuel', '700.00', 'photos/exp1.jpg', $this->salesman);
    expect($exp1->within_cap)->toBeTrue();
    $exp2 = $van->recordExpense($trip, 'meal', '500.00', 'photos/exp2.jpg', $this->salesman);
    expect($exp2->within_cap)->toBeFalse();

    // Cash limit exceeded -> alert + same-day bank deposit
    $cashCheck = $van->checkCashHoldingLimit($trip, '25000.00', $this->salesman);
    expect($cashCheck['exceeded'])->toBeTrue();
    $deposit = $van->recordBankDeposit($trip, $this->bankAccountId, 'CBE-VAN-991', '20000.00', $this->salesman);
    expect($deposit->amount)->toBe('20000.00');

    // Accident without police ref fails; with police ref & supervisor count succeeds
    expect(fn () => $van->recordIncident($trip, TripIncident::TYPE_ACCIDENT, null, null, 'Minor bump', $this->salesman))
        ->toThrow(InvalidArgumentException::class);
    $inc = $van->recordIncident($trip, TripIncident::TYPE_ACCIDENT, 'POL-SHA-44', ['intact_cases' => 40], 'Side swipe', $this->salesman);
    expect($inc->insurance_claim_status)->toBe(TripIncident::CLAIM_FILED);

    // Breakdown transfer to backup van
    $backupTrip = $van->requestTrip([
        'branch_id' => $this->sha->id,
        'vehicle' => 'OR-3-VAN-BACKUP',
        'salesman_id' => $this->backupSalesman->id,
        'route_id' => $this->routeId,
    ], [], $this->dispatcher);

    $van->transferToBackupVan($trip, $backupTrip, [['product_id' => $this->cokeRgbId, 'qty_units' => 480]], $this->dispatcher);
    expect($backupTrip->loadLines()->where('product_id', $this->cokeRgbId)->firstOrFail()->topup_units)->toBe(480);

    // Field notes: price dispute, lost sale, and optional outlet visit
    $van->recordFieldNote($trip, TripFieldNote::TYPE_PRICE_DISPUTE, 'Shop asked for depot price', $this->salesman);
    $van->recordFieldNote($trip, TripFieldNote::TYPE_LOST_SALE, 'Out of 500ml PET', $this->salesman, null, $this->cokeRgbId, 5);
    $visit = $van->recordFieldNote($trip, TripFieldNote::TYPE_OUTLET_VISIT, 'Visited Kiosk A', $this->salesman);
    expect($visit->note_type)->toBe(TripFieldNote::TYPE_OUTLET_VISIT);
});
