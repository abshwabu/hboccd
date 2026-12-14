<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Contracts\EmptiesReconciliationServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\Filament\Pages\EmptiesBalancesPage;
use App\Modules\Empties\Filament\Resources\EmptiesReconciliationRunResource;
use App\Modules\Empties\Jobs\RunWeeklyEmptiesReconciliationJob;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Models\EmptiesReceipt;
use App\Modules\Empties\Models\EmptiesReconciliationRun;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Warehouse\Contracts\AdjustmentServiceContract;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Models\Investigation;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    $this->branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->branch->id);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $clerkRoleId = (int) DB::table('roles')->where('name', 'Empties Clerk')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $wmRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $skRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->opsManager = User::factory()->create();
    $this->clerk = User::factory()->create();
    $this->finance = User::factory()->create();
    $this->warehouseManager = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->opsManager->id, 'role_id' => $opsRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->clerk->id, 'role_id' => $clerkRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->warehouseManager->id, 'role_id' => $wmRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $skRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->bottleItemId = (int) DB::table('returnable_items')->where('type', 'bottle')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');
    $this->emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');
});

test('weekly reconciliation calculates balances cleanly and opens a Module 07 Investigation for Operations Manager when variance exceeds 1%', function (): void {
    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);
    /** @var EmptiesReconciliationServiceContract $recon */
    $recon = app(EmptiesReconciliationServiceContract::class);

    $periodStart = CarbonImmutable::parse('2026-12-07', 'Africa/Addis_Ababa');
    $periodEnd = CarbonImmutable::parse('2026-12-13', 'Africa/Addis_Ababa');

    // Opening stock before period: 100 crates
    $ledger->recordComponentMovement(
        branchId: $this->branch->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: 100,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'opening_balance',
        documentId: 1,
        documentNo: 'OPEN-1',
        user: $this->clerk,
        postedAt: $periodStart->subDays(2),
    );

    // Collected 50 crates during period, returned 30 crates to bottler -> expected closing = 120, actual = 120 (0% variance)
    $ledger->recordComponentMovement(
        branchId: $this->branch->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: 50,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'empties_receipt',
        documentId: 10,
        documentNo: 'EMP-10',
        user: $this->clerk,
        postedAt: $periodStart->addDays(1),
    );

    $ledger->recordComponentMovement(
        branchId: $this->branch->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: -30,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'empties_receipt',
        documentId: 11,
        documentNo: 'EMP-11',
        user: $this->clerk,
        postedAt: $periodStart->addDays(2),
    );

    $cleanRun = $recon->runForBranch($this->branch->id, $periodStart, $periodEnd, $this->opsManager);
    expect($cleanRun->opening_balance)->toBe(100);
    expect($cleanRun->collected_from_customers_and_vans_qty)->toBe(50);
    expect($cleanRun->returned_to_bottler_qty)->toBe(30);
    expect($cleanRun->closing_balance)->toBe(120);
    expect($cleanRun->variance_qty)->toBe(0);
    expect($cleanRun->exceeded_threshold)->toBeFalse();
    expect($cleanRun->investigation_id)->toBeNull();

    // Now record a 15-crate unexplained shortage adjustment (-15) so actual closing = 105 vs expected 120 -> variance > 1%
    $ledger->recordComponentMovement(
        branchId: $this->branch->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: -15,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'empties_count_adjustment',
        documentId: 99,
        documentNo: 'ADJ-EMP-99',
        user: $this->warehouseManager,
        postedAt: $periodStart->addDays(3),
    );

    $varianceRun = $recon->runForBranch($this->branch->id, $periodStart, $periodEnd, $this->opsManager);
    expect($varianceRun->closing_balance)->toBe(105);
    expect($varianceRun->expected_closing_balance)->toBe(120);
    expect($varianceRun->variance_qty)->toBe(-15);
    expect($varianceRun->exceeded_threshold)->toBeTrue();
    expect($varianceRun->investigation_id)->not->toBeNull();

    $inv = Investigation::withoutGlobalScopes()->find($varianceRun->investigation_id);
    expect($inv)->not->toBeNull();
    expect($inv->owner_id)->toBe($this->opsManager->id);
    expect($inv->source_type)->toBe(EmptiesReconciliationRun::class);
    expect($inv->source_id)->toBe($varianceRun->id);

    // Scheduled job runs across all active branches
    (new RunWeeklyEmptiesReconciliationJob)->handle($recon);
    expect(EmptiesReconciliationRun::withoutGlobalScopes()->count())->toBeGreaterThanOrEqual(4);
});

test('monthly full count exposes empties area lines and posts adjustments through EmptiesService', function (): void {
    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);
    /** @var CountPlannerContract $planner */
    $planner = app(CountPlannerContract::class);
    /** @var BlindCountServiceContract $blind */
    $blind = app(BlindCountServiceContract::class);
    /** @var AdjustmentServiceContract $adjustments */
    $adjustments = app(AdjustmentServiceContract::class);
    /** @var EmptiesServiceContract $emptiesSvc */
    $emptiesSvc = app(EmptiesServiceContract::class);

    // Put 50 crates in depot empties_stock
    $ledger->recordComponentMovement(
        branchId: $this->branch->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: 50,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'opening_balance',
        documentId: 2,
        documentNo: 'OPEN-2',
        user: $this->clerk,
    );

    // Plan monthly full count (witness = Finance/Accountant)
    $session = $planner->planMonthlyFullCount($this->branch->id, $this->finance, '2026-12-31', $this->warehouseManager);
    $emptiesLines = $session->lines->whereNotNull('returnable_item_id');
    expect($emptiesLines->count())->toBeGreaterThanOrEqual(2);

    // Blind sheet exposes empties lines without system_units/variance_units
    $sheet = $blind->blindSheetPayload($session, $this->storekeeper);
    $crateSheetLine = collect($sheet['lines'])->firstWhere('returnable_item_id', $this->crateItemId);
    expect($crateSheetLine)->not->toBeNull();
    expect($crateSheetLine['is_empties_line'])->toBeTrue();
    expect(array_key_exists('system_units', $crateSheetLine))->toBeFalse();

    // Submit Count 1: count 45 crates (5 short of 50) and 0 for other returnables
    $count1Payload = $session->lines->map(fn ($l): array => [
        'line_id' => $l->id,
        'count1_cases' => $l->returnable_item_id === $this->crateItemId ? 45 : 0,
        'count1_loose' => 0,
    ])->values()->all();

    $blind->submitCount1($session, $count1Payload, $this->storekeeper);

    // Office user enters system quantities -> crate line variance is -5
    $result = $blind->enterSystemQuantities($session->refresh(), $this->warehouseManager);
    $crateLine = $session->lines()->where('returnable_item_id', $this->crateItemId)->firstOrFail();
    expect($crateLine->system_units)->toBe(50);
    expect($crateLine->variance_units)->toBe(-5);
    expect($result['recount_required_line_ids'])->toContain($crateLine->id);

    // Create, approve, and post adjustment for the -5 crates -> posts through EmptiesService
    $adj = $adjustments->createAndRequest(
        header: [
            'branch_id' => $this->branch->id,
            'count_session_id' => $session->id,
            'reason' => 'Monthly full count empties shortage',
        ],
        lines: [
            [
                'returnable_item_id' => $this->crateItemId,
                'qty_delta_units' => -5,
            ],
        ],
        requester: $this->warehouseManager,
    );

    expect((string) Rounding::money($adj->total_value))->toBe('750.00'); // 5 crates * 150.00 ETB

    $adj = $adjustments->approve($adj, $this->opsManager);
    $adj = $adjustments->post($adj, $this->gm);

    expect($adj->status)->toBe('posted');

    // Verify depot empties_stock dropped from 50 to 45 crates via EmptiesService
    $depotLines = collect($emptiesSvc->depotCountLines($this->branch->id));
    expect($depotLines->firstWhere('returnable_item_id', $this->crateItemId)['system_qty'])->toBe(45);
});

test('Filament screens and Field PWA empties recount-sort API work with idempotency', function (): void {
    $this->actingAs($this->opsManager);
    expect(EmptiesReconciliationRunResource::canAccess())->toBeTrue();
    expect(EmptiesBalancesPage::canAccess())->toBeTrue();

    $customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->branch->id,
        'code' => 'CUST-PWA-EMP-1',
        'name' => 'PWA Empties Customer',
        'type' => Customer::TYPE_ACCOUNT,
        'credit_limit' => '50000.00',
    ]);

    /** @var EmptiesReceiptServiceContract $receiptSvc */
    $receiptSvc = app(EmptiesReceiptServiceContract::class);
    $receipt = $receiptSvc->createDraft(
        header: [
            'branch_id' => $this->branch->id,
            'reference_type' => EmptiesReceipt::REF_CUSTOMER_DEPOT,
            'party_type' => EmptiesLedgerEntry::PARTY_CUSTOMER,
            'party_id' => $customer->id,
        ],
        lines: [
            [
                'returnable_item_id' => $this->crateItemId,
                'qty_counted_at_source' => 10,
            ],
        ],
        clerk: $this->clerk,
    );

    $lineId = $receipt->lines->firstOrFail()->id;

    Sanctum::actingAs($this->clerk);

    $this->getJson('/api/field/v1/empties-receipts?branch_id='.$this->branch->id)
        ->assertOk()
        ->assertJsonPath('data.0.id', $receipt->id);

    $idempotencyKey = (string) Str::uuid();
    $payload = [
        'lines' => [[
            'line_id' => $lineId,
            'qty_recounted_at_warehouse' => 10,
            'qty_good' => 8,
            'qty_damaged' => 1,
            'qty_foreign' => 1,
            'qty_broken' => 0,
        ]],
    ];

    $first = $this->postJson("/api/field/v1/empties-receipts/{$receipt->id}/recount-sort", $payload, [
        'Idempotency-Key' => $idempotencyKey,
    ])->assertOk();

    // Idempotent replay
    $second = $this->postJson("/api/field/v1/empties-receipts/{$receipt->id}/recount-sort", $payload, [
        'Idempotency-Key' => $idempotencyKey,
    ])->assertOk();

    expect($first->json('data.total_credit_etb'))->toBe('1200.00'); // 8 good * 150.00 ETB
    expect($second->json('data.total_credit_etb'))->toBe('1200.00');
});
