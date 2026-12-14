<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Contracts\PickListFactory;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\PickLine;
use App\Modules\Warehouse\Models\PickList;
use App\Modules\Warehouse\Models\Zone;
use App\Modules\Warehouse\Services\RealPickListFactory;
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

    $pickerRoleId = (int) DB::table('roles')->where('name', 'Picker/Checker/Loader')->value('id');
    $skRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $wmRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->picker = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->supervisor = User::factory()->create();
    $this->clerk = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->picker->id, 'role_id' => $pickerRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $skRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->supervisor->id, 'role_id' => $wmRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->clerk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->fantaRgbId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    $zoneA = Zone::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'A-FAST',
        'name' => 'Zone A Fast',
        'type' => Zone::TYPE_MAIN,
        'is_active' => true,
    ]);
    $zoneB = Zone::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'B-BULK',
        'name' => 'Zone B Bulk',
        'type' => Zone::TYPE_SUB_MAIN,
        'is_active' => true,
    ]);

    $this->locA = Location::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'zone_id' => $zoneA->id,
        'code' => 'A-01',
        'name' => 'Aisle A Slot 1',
        'pick_priority' => 1,
        'is_active' => true,
    ]);
    $this->locB = Location::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'zone_id' => $zoneB->id,
        'code' => 'B-01',
        'name' => 'Aisle B Slot 1',
        'pick_priority' => 2,
        'is_active' => true,
    ]);

    $this->batchCoke = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'PK-COKE-1',
        'production_date' => '2026-11-01',
        'expiry_date' => '2027-05-01',
        'status' => 'active',
    ]);
    $this->batchFanta = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->fantaRgbId,
        'batch_code' => 'PK-FANTA-1',
        'production_date' => '2026-11-01',
        'expiry_date' => '2027-06-01',
        'status' => 'active',
    ]);

    $stock = app(StockServiceContract::class);
    $stock->receive($this->cokeRgbId, $this->batchCoke->id, $this->locB->id, 240, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 1, 'OP-PK-1', $this->gm->id, 'Coke in Zone B'));
    $stock->receive($this->fantaRgbId, $this->batchFanta->id, $this->locA->id, 240, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 2, 'OP-PK-2', $this->gm->id, 'Fanta in Zone A'));
});

test('RealPickListFactory is bound, lines allocate FEFO sorted by location path, and multi-drop loads last drop first', function (): void {
    expect(app(PickListFactory::class))->toBeInstanceOf(RealPickListFactory::class);

    /** @var PickListServiceContract $svc */
    $svc = app(PickListServiceContract::class);

    // Request Zone B item first (drop 1) and Zone A item second (drop 3)
    $pickList = $svc->createPickList(
        branchId: $this->sha->id,
        sourceType: PickList::SOURCE_VAN_LOAD,
        sourceId: 501,
        items: [
            ['product_id' => $this->cokeRgbId, 'qty_units' => 48, 'drop_sequence' => 1],
            ['product_id' => $this->fantaRgbId, 'qty_units' => 24, 'drop_sequence' => 3],
        ],
        creator: $this->supervisor,
        truckRouteRef: 'VAN-01 / ROUTE-SOUTH',
    );

    // Picker route: sorted by location_path -> A-FAST/0001/A-01 comes BEFORE B-BULK/0002/B-01
    expect($pickList->lines)->toHaveCount(2);
    expect($pickList->lines[0]->location_id)->toBe($this->locA->id);
    expect($pickList->lines[1]->location_id)->toBe($this->locB->id);

    // Vehicle load order: last drop first (drop_sequence 3 before drop_sequence 1)
    $loadLines = $svc->loadOrderLines($pickList);
    expect($loadLines[0]->drop_sequence)->toBe(3);
    expect($loadLines[1]->drop_sequence)->toBe(1);
});

test('short-pick requires S/D/L/O reason, adjusts depot sales invoice via Module 09 contract, enforces SoD Rule 5, and consumes reservations on release', function (): void {
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);
    /** @var StockServiceContract $stock */
    $stock = app(StockServiceContract::class);

    $customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-PK-01',
        'name' => 'Pick Test Account',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '100000.00',
    ]);

    // Order 4 cases (96 units) of Coke -> reserves 96 units
    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 4]],
        clerk: $this->clerk,
    );
    $invoice = $sales->createInvoice($order, 'FS-PK-01', '0.00', $this->clerk);
    $originalNetDue = $invoice->net_due;

    $pickList = $pickSvc->createPickList(
        branchId: $this->sha->id,
        sourceType: PickList::SOURCE_SALES_ORDER,
        sourceId: $order->id,
        items: $order->reservation_allocations ?? [],
        creator: $this->supervisor,
    );

    $lineId = $pickList->lines->firstOrFail()->id;

    // Short-pick without reason fails
    expect(fn () => $pickSvc->submitPick($pickList, [[
        'line_id' => $lineId,
        'picked_units' => 72,
    ]], $this->picker))->toThrow(InvalidArgumentException::class);

    // Short-pick with reason 'D' (Damaged): 72 picked (24 units = 1 case short)
    $pickList = $pickSvc->submitPick($pickList, [[
        'line_id' => $lineId,
        'picked_units' => 72,
        'short_reason' => PickLine::SHORT_DAMAGED,
    ]], $this->picker);

    expect($pickList->status)->toBe(PickList::STATUS_PICKED);
    expect($pickList->lines->firstOrFail()->short_reason)->toBe('D');

    // Verify depot invoice was adjusted via Module 09 contract and audited
    expect((string) $invoice->refresh()->net_due)->not->toBe((string) $originalNetDue);
    expect(AuditLog::query()->where('action', 'short_pick_invoice_adjustment')->exists())->toBeTrue();

    // Loading blocked BEFORE verification
    expect(fn () => $pickSvc->markLoaded($pickList, $this->picker))->toThrow(DomainException::class);

    // SoD Rule 5: picker cannot verify own pick (even if given supervisor role)
    $wmRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $this->picker->id,
        'role_id' => $wmRoleId,
        'branch_id' => $this->sha->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => $pickSvc->verifyPick($pickList, [[
        'line_id' => $lineId,
        'verified_units' => 72,
    ]], $this->picker))->toThrow(DomainException::class);

    // Second person (Storekeeper) verifies -> status = verified
    $pickList = $pickSvc->verifyPick($pickList, [[
        'line_id' => $lineId,
        'verified_units' => 72,
    ]], $this->storekeeper);

    expect($pickList->status)->toBe(PickList::STATUS_VERIFIED);
    expect($pickList->verifier_id)->toBe($this->storekeeper->id);

    // Load -> Release consumes 72 reserved units (96 - 72 = 24 remaining reserved)
    $pickList = $pickSvc->markLoaded($pickList, $this->picker);
    expect($pickList->status)->toBe(PickList::STATUS_LOADED);

    $pickList = $pickSvc->releasePickList($pickList, $this->supervisor);
    expect($pickList->status)->toBe(PickList::STATUS_RELEASED);
    expect($stock->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::RESERVED))->toBe(24);
});
