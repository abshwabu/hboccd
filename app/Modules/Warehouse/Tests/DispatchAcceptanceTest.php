<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Contracts\DispatchGateway;
use App\Modules\Sales\Events\SaleReleased;
use App\Modules\Warehouse\Contracts\DispatchSheetServiceContract;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Events\VanLoadReleased;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\PickLine;
use App\Modules\Warehouse\Models\PickList;
use App\Modules\Warehouse\Models\Zone;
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
        WarehouseLayoutSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $pickerRoleId = (int) DB::table('roles')->where('name', 'Picker/Checker/Loader')->value('id');
    $skRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $wmRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $dispRoleId = (int) DB::table('roles')->where('name', 'Dispatcher')->value('id');
    $secRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->picker = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->storekeeper = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->supervisor = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->dispatcher = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->security = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->clerk = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->gm = User::factory()->create(['password' => bcrypt('secret123')]);

    DB::table('role_assignments')->insert([
        ['user_id' => $this->picker->id, 'role_id' => $pickerRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $skRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->supervisor->id, 'role_id' => $wmRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->dispatcher->id, 'role_id' => $dispRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->security->id, 'role_id' => $secRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->clerk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->fantaRgbId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');
    $this->cokePetId = (int) DB::table('products')->where('code', 'COKE-500-PET-12')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    $zoneA = Zone::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'code' => 'A-1', 'name' => 'Zone A', 'type' => Zone::TYPE_MAIN, 'is_active' => true]);
    $zoneB = Zone::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'code' => 'B-2', 'name' => 'Zone B', 'type' => Zone::TYPE_SUB_MAIN, 'is_active' => true]);
    $zoneC = Zone::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'code' => 'C-3', 'name' => 'Zone C', 'type' => Zone::TYPE_MAIN, 'is_active' => true]);

    $this->locA = Location::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'zone_id' => $zoneA->id, 'code' => 'A-01', 'name' => 'A1', 'pick_priority' => 1, 'is_active' => true]);
    $this->locB = Location::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'zone_id' => $zoneB->id, 'code' => 'B-01', 'name' => 'B1', 'pick_priority' => 2, 'is_active' => true]);
    $this->locC = Location::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'zone_id' => $zoneC->id, 'code' => 'C-01', 'name' => 'C1', 'pick_priority' => 3, 'is_active' => true]);

    $this->cokeEarly = Batch::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'product_id' => $this->cokeRgbId, 'batch_code' => 'M10-COKE-EARLY', 'production_date' => '2026-10-01', 'expiry_date' => '2027-02-01', 'status' => 'active']);
    $this->cokeLate = Batch::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'product_id' => $this->cokeRgbId, 'batch_code' => 'M10-COKE-LATE', 'production_date' => '2026-12-01', 'expiry_date' => '2027-09-01', 'status' => 'active']);
    $this->fantaBatch = Batch::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'product_id' => $this->fantaRgbId, 'batch_code' => 'M10-FANTA-1', 'production_date' => '2026-11-01', 'expiry_date' => '2027-05-01', 'status' => 'active']);
    $this->petBatch = Batch::withoutGlobalScopes()->create(['branch_id' => $this->sha->id, 'product_id' => $this->cokePetId, 'batch_code' => 'M10-PET-1', 'production_date' => '2026-11-01', 'expiry_date' => '2027-06-01', 'status' => 'active']);

    $stock = app(StockServiceContract::class);
    $stock->receive($this->cokeRgbId, $this->cokeEarly->id, $this->locC->id, 120, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 1, 'OP-M10-1', $this->gm->id, 'Early Coke in C'));
    $stock->receive($this->cokeRgbId, $this->cokeLate->id, $this->locA->id, 240, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 2, 'OP-M10-2', $this->gm->id, 'Late Coke in A'));
    $stock->receive($this->fantaRgbId, $this->fantaBatch->id, $this->locB->id, 240, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 3, 'OP-M10-3', $this->gm->id, 'Fanta in B'));
    $stock->receive($this->cokePetId, $this->petBatch->id, $this->locA->id, 240, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 4, 'OP-M10-4', $this->gm->id, 'PET in A'));
});

test('acceptance: FEFO allocation sorted by location path and last-drop-first ordering for three drops', function (): void {
    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);

    // Three drops: Drop 1 (Coke -> FEFO picks cokeEarly in locC), Drop 2 (Fanta in locB), Drop 3 (PET in locA)
    $pickList = $pickSvc->createPickList(
        branchId: $this->sha->id,
        sourceType: PickList::SOURCE_VAN_LOAD,
        sourceId: 1001,
        items: [
            ['product_id' => $this->cokeRgbId, 'qty_units' => 48, 'drop_sequence' => 1],
            ['product_id' => $this->fantaRgbId, 'qty_units' => 48, 'drop_sequence' => 2],
            ['product_id' => $this->cokePetId, 'qty_units' => 24, 'drop_sequence' => 3],
        ],
        creator: $this->dispatcher,
        truckRouteRef: 'TRUCK-3DROP',
    );

    // FEFO picked cokeEarly (2027-02-01) over cokeLate (2027-09-01)
    $cokeLine = $pickList->lines->firstWhere('product_id', $this->cokeRgbId);
    expect($cokeLine?->batch_id)->toBe($this->cokeEarly->id);

    // Picker lines sorted by location_path: A-1 -> B-2 -> C-3
    expect($pickList->lines[0]->location_id)->toBe($this->locA->id);
    expect($pickList->lines[1]->location_id)->toBe($this->locB->id);
    expect($pickList->lines[2]->location_id)->toBe($this->locC->id);

    // Load order: last drop first -> Drop 3, Drop 2, Drop 1
    $loadOrder = $pickSvc->loadOrderLines($pickList);
    expect(array_map(static fn (PickLine $l): int => $l->drop_sequence, $loadOrder))->toBe([3, 2, 1]);
});

test('acceptance: picker cannot verify own pick, second user verifies, loading blocked before verification, short-pick D adjusts order and notifies', function (): void {
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);

    $customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-M10-ACC',
        'name' => 'Module 10 Acceptance Account',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '100000.00',
    ]);

    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $customer->id],
        lines: [['product_id' => $this->fantaRgbId, 'qty_cases' => 4]],
        clerk: $this->clerk,
    );
    $invoice = $sales->createInvoice($order, 'FS-M10-SP', '0.00', $this->clerk);
    $beforeNet = $invoice->net_due;

    $pickList = $pickSvc->createPickList($this->sha->id, PickList::SOURCE_SALES_ORDER, $order->id, $order->reservation_allocations ?? [], $this->dispatcher);
    $lineId = $pickList->lines->firstOrFail()->id;

    // Missing short-pick reason rejected
    expect(fn () => $pickSvc->submitPick($pickList, [['line_id' => $lineId, 'picked_units' => 72]], $this->picker))
        ->toThrow(InvalidArgumentException::class);

    // Short-pick with reason D reduces order/invoice and notifies Order Desk
    $notifBefore = DB::table('notifications')->count();
    $pickList = $pickSvc->submitPick($pickList, [[
        'line_id' => $lineId,
        'picked_units' => 72,
        'short_reason' => PickLine::SHORT_DAMAGED,
    ]], $this->picker);

    expect((string) $invoice->refresh()->net_due)->not->toBe((string) $beforeNet);
    expect(DB::table('notifications')->count())->toBeGreaterThan($notifBefore);

    // Loading blocked before verification
    expect(fn () => $pickSvc->markLoaded($pickList, $this->picker))->toThrow(DomainException::class);

    // Picker cannot verify own pick (even with supervisor role)
    $wmRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $this->picker->id,
        'role_id' => $wmRoleId,
        'branch_id' => $this->sha->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 72]], $this->picker))
        ->toThrow(DomainException::class);

    // Second user (Storekeeper) verifies -> loading now succeeds
    $pickList = $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 72]], $this->storekeeper);
    expect($pickList->status)->toBe(PickList::STATUS_VERIFIED);

    $pickList = $pickSvc->markLoaded($pickList, $this->picker);
    expect($pickList->status)->toBe(PickList::STATUS_LOADED);
});

test('acceptance: checklist, inspection, and gate match gate release; idempotent gate-out posts stock issue once; van load emits VanLoadReleased', function (): void {
    Event::fake([SaleReleased::class, VanLoadReleased::class]);

    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);
    /** @var DispatchSheetServiceContract $dispatchSvc */
    $dispatchSvc = app(DispatchSheetServiceContract::class);
    /** @var DispatchGateway $gateway */
    $gateway = app(DispatchGateway::class);
    /** @var VehicleInspectionGate $inspection */
    $inspection = app(VehicleInspectionGate::class);
    /** @var StockServiceContract $stock */
    $stock = app(StockServiceContract::class);

    $customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-M10-GATE',
        'name' => 'Module 10 Gate Customer',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '100000.00',
    ]);

    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $customer->id],
        lines: [['product_id' => $this->fantaRgbId, 'qty_cases' => 3]],
        clerk: $this->clerk,
    );
    $sales->createInvoice($order, 'FS-M10-GT', '0.00', $this->clerk);

    $pickList = $pickSvc->createPickList($this->sha->id, PickList::SOURCE_SALES_ORDER, $order->id, $order->reservation_allocations ?? [], $this->dispatcher);
    $lineId = $pickList->lines->firstOrFail()->id;
    $pickList = $pickSvc->submitPick($pickList, [['line_id' => $lineId, 'picked_units' => 72]], $this->picker);
    $pickList = $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 72]], $this->storekeeper);

    $sheet = $dispatchSvc->createFromPickList($pickList, [
        'vehicle_id' => 'AA-3-M10-01',
        'driver_or_salesman' => 'Girma Collector',
        'seal_no' => 'SEAL-M10-01',
    ], $this->picker);

    // Incomplete dispatch checklist blocks sign-off
    expect(fn () => $dispatchSvc->completeJointLoadAndSignoff(
        $sheet,
        ['last_drop_first' => true, 'seal_applied' => false],
        $this->storekeeper,
        'secret123',
        'Girma Collector',
    ))->toThrow(DomainException::class);

    // Complete dispatch checklist + joint sign-off
    $sheet = $dispatchSvc->completeJointLoadAndSignoff(
        $sheet,
        [
            'last_drop_first' => true,
            'load_equals_pick_list' => true,
            'seal_applied' => true,
            'vehicle_clean_tarp_secure' => true,
            'gate_pass_issued' => true,
        ],
        $this->storekeeper,
        'secret123',
        'Girma Collector',
    );

    $pass = $gateway->issueGatePass($this->sha->id, $sheet->id, $this->dispatcher);

    // Release without passing inspection is blocked
    expect(fn () => $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'AA-3-M10-01',
        'driver' => 'Girma Collector',
        'load_matched' => true,
        'odometer_out' => 50000,
    ], $this->security))->toThrow(DomainException::class);

    // Pass inspection
    $inspection->inspect($this->sha->id, $sheet->id, [
        'tyres' => true,
        'lights' => true,
        'brakes' => true,
        'tarp' => true,
        'fuel' => true,
        'cleanliness' => true,
    ], $this->security);

    // Gate mismatch (load differs from documents) blocks release
    expect(fn () => $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'AA-3-M10-01',
        'driver' => 'Girma Collector',
        'load_matched' => false,
        'odometer_out' => 50000,
        'mismatch_notes' => '1 extra case found on truck',
    ], $this->security))->toThrow(DomainException::class);

    // Clean gate-out + repeat call (idempotent) posts stock issue EXACTLY ONCE
    $issueCountBefore = DB::table('stock_ledger')->where('document_no', $pickList->pick_no)->count();
    $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'AA-3-M10-01',
        'driver' => 'Girma Collector',
        'load_matched' => true,
        'odometer_out' => 50000,
    ], $this->security);
    $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'AA-3-M10-01',
        'driver' => 'Girma Collector',
        'load_matched' => true,
        'odometer_out' => 50000,
    ], $this->security);

    expect(DB::table('stock_ledger')->where('document_no', $pickList->pick_no)->count())->toBe($issueCountBefore + 1);
    expect($stock->balanceUnits($this->sha->id, $this->fantaRgbId, StockStatus::RESERVED))->toBe(0);
    Event::assertDispatchedTimes(SaleReleased::class, 1);

    // Van load release emits VanLoadReleased with opening counts
    $vanPick = $pickSvc->createPickList($this->sha->id, PickList::SOURCE_VAN_LOAD, 2002, [['product_id' => $this->cokePetId, 'qty_units' => 120]], $this->dispatcher);
    $vlId = $vanPick->lines->firstOrFail()->id;
    $vanPick = $pickSvc->submitPick($vanPick, [['line_id' => $vlId, 'picked_units' => 120]], $this->picker);
    $vanPick = $pickSvc->verifyPick($vanPick, [['line_id' => $vlId, 'verified_units' => 120]], $this->storekeeper);

    $vanSheet = $dispatchSvc->createFromPickList($vanPick, [
        'vehicle_id' => 'OR-3-VAN-2002',
        'driver_or_salesman' => 'Tola Van Driver',
        'seal_no' => 'SEAL-V2002',
        'empties_issued' => [['returnable_item_id' => $this->crateItemId, 'qty' => 15]],
        'space_kept_for_returns' => true,
    ], $this->picker);
    $vanSheet = $dispatchSvc->completeJointLoadAndSignoff(
        $vanSheet,
        [
            'last_drop_first' => true,
            'load_equals_pick_list' => true,
            'seal_applied' => true,
            'vehicle_clean_tarp_secure' => true,
            'gate_pass_issued' => true,
        ],
        $this->storekeeper,
        'secret123',
        'Tola Van Driver',
    );
    $vanPass = $gateway->issueGatePass($this->sha->id, $vanSheet->id, $this->dispatcher);
    $inspection->inspect($this->sha->id, $vanSheet->id, [
        'tyres' => true,
        'lights' => true,
        'brakes' => true,
        'tarp' => true,
        'fuel' => true,
        'cleanliness' => true,
    ], $this->security);

    $gateway->gateOut($vanPass->qrToken, [
        'vehicle_plate' => 'OR-3-VAN-2002',
        'driver' => 'Tola Van Driver',
        'load_matched' => true,
        'odometer_out' => 8800,
    ], $this->security);

    Event::assertDispatched(VanLoadReleased::class, fn (VanLoadReleased $e): bool => $e->vanLoadId === 2002
        && $e->openingFullGoods[0]['qty_units'] === 120
        && $e->emptiesIssued[0]['qty'] === 15);
});
