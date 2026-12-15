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
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Warehouse\Contracts\DispatchSheetServiceContract;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Events\VanLoadReleased;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\DispatchSheet;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\PickList;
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
    $dispRoleId = (int) DB::table('roles')->where('name', 'Dispatcher')->value('id');
    $vanRoleId = (int) DB::table('roles')->where('name', 'Salesman/Van driver')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->picker = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->storekeeper = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->dispatcher = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->salesman = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->gm = User::factory()->create(['password' => bcrypt('secret123')]);

    DB::table('role_assignments')->insert([
        ['user_id' => $this->picker->id, 'role_id' => $pickerRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $skRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->dispatcher->id, 'role_id' => $dispRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->salesman->id, 'role_id' => $vanRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    $location = Location::withoutGlobalScopes()->where('branch_id', $this->sha->id)->firstOrFail();
    $batch = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'DSP-COKE-1',
        'production_date' => '2026-11-01',
        'expiry_date' => '2027-06-01',
        'status' => 'active',
    ]);

    app(StockServiceContract::class)->receive(
        $this->cokeRgbId,
        $batch->id,
        $location->id,
        480,
        StockStatus::AVAILABLE,
        new StockDocumentRef('opening_stock', 1, 'OP-DSP-1', $this->gm->id, 'Opening stock'),
    );
});

test('van load dispatch sheet enforces verified pick list, checklist, joint sign-offs, and dispatches VanLoadReleased with opening stock', function (): void {
    Event::fake([VanLoadReleased::class]);

    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);
    /** @var DispatchSheetServiceContract $dispatchSvc */
    $dispatchSvc = app(DispatchSheetServiceContract::class);

    $pickList = $pickSvc->createPickList(
        branchId: $this->sha->id,
        sourceType: PickList::SOURCE_VAN_LOAD,
        sourceId: 801,
        items: [['product_id' => $this->cokeRgbId, 'qty_units' => 240, 'drop_sequence' => 1]],
        creator: $this->dispatcher,
        truckRouteRef: 'ROUTE-SHASH-NORTH',
    );

    // Blocked while pick list is not verified
    expect(fn () => $dispatchSvc->createFromPickList($pickList, [
        'vehicle_id' => 'OR-3-44556',
        'driver_or_salesman' => $this->salesman->name,
    ], $this->picker))->toThrow(DomainException::class);

    // Pick & verify (SoD Rule 5)
    $lineId = $pickList->lines->firstOrFail()->id;
    $pickList = $pickSvc->submitPick($pickList, [['line_id' => $lineId, 'picked_units' => 240]], $this->picker);
    $pickList = $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 240]], $this->storekeeper);

    $sheet = $dispatchSvc->createFromPickList($pickList, [
        'vehicle_id' => 'OR-3-44556',
        'driver_or_salesman' => $this->salesman->name,
        'driver_user_id' => $this->salesman->id,
        'route' => 'ROUTE-SHASH-NORTH',
        'seal_no' => 'SEAL-99100',
        'empties_issued' => [['returnable_item_id' => $this->crateItemId, 'qty' => 20]],
        'space_kept_for_returns' => true,
    ], $this->picker);

    expect($sheet->dispatch_type)->toBe(DispatchSheet::TYPE_VAN_LOAD);
    expect($sheet->opening_full_goods[0]['qty_units'])->toBe(240);
    expect($sheet->space_kept_for_returns)->toBeTrue();

    // Incomplete checklist blocks sign-off
    expect(fn () => $dispatchSvc->completeJointLoadAndSignoff(
        sheet: $sheet,
        checklistAnswers: ['last_drop_first' => true, 'load_equals_pick_list' => false],
        storekeeper: $this->storekeeper,
        storekeeperSecret: 'secret123',
        driverOrCustomerName: $this->salesman->name,
        driverUser: $this->salesman,
        driverSecret: 'secret123',
    ))->toThrow(DomainException::class);

    // Complete checklist + joint sign-off (storekeeper + salesman)
    $allChecked = [
        'last_drop_first' => true,
        'load_equals_pick_list' => true,
        'seal_applied' => true,
        'vehicle_clean_tarp_secure' => true,
        'gate_pass_issued' => true,
    ];

    $sheet = $dispatchSvc->completeJointLoadAndSignoff(
        sheet: $sheet,
        checklistAnswers: $allChecked,
        storekeeper: $this->storekeeper,
        storekeeperSecret: 'secret123',
        driverOrCustomerName: $this->salesman->name,
        driverUser: $this->salesman,
        driverSecret: 'secret123',
    );

    expect($sheet->status)->toBe(DispatchSheet::STATUS_SIGNED_OFF);
    expect($sheet->checklist_run_id)->not->toBeNull();
    expect(DB::table('document_signoffs')->where('document_id', $sheet->id)->where('document_type', DispatchSheet::class)->count())->toBe(2);

    // Dispatch -> fires VanLoadReleased with opening full goods & empties
    $sheet = $dispatchSvc->dispatch($sheet, $this->dispatcher, consumeReservations: false);
    expect($sheet->status)->toBe(DispatchSheet::STATUS_DISPATCHED);

    Event::assertDispatched(VanLoadReleased::class, function (VanLoadReleased $event) use ($sheet): bool {
        return $event->dispatchSheetId === $sheet->id
            && $event->vanLoadId === 801
            && $event->openingFullGoods[0]['qty_units'] === 240
            && $event->emptiesIssued[0]['qty'] === 20;
    });
});

test('customer depot pick-up uses same dispatch sheet with customer truck and customer delivery-note signature', function (): void {
    Event::fake([VanLoadReleased::class]);

    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);
    /** @var DispatchSheetServiceContract $dispatchSvc */
    $dispatchSvc = app(DispatchSheetServiceContract::class);

    $pickList = $pickSvc->createPickList(
        branchId: $this->sha->id,
        sourceType: PickList::SOURCE_SALES_ORDER,
        sourceId: 905,
        items: [['product_id' => $this->cokeRgbId, 'qty_units' => 120, 'drop_sequence' => 1]],
        creator: $this->dispatcher,
    );
    $lineId = $pickList->lines->firstOrFail()->id;
    $pickList = $pickSvc->submitPick($pickList, [['line_id' => $lineId, 'picked_units' => 120]], $this->picker);
    $pickList = $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 120]], $this->storekeeper);

    $sheet = $dispatchSvc->createFromPickList($pickList, [
        'vehicle_id' => 'AA-3-CUST-77',
        'driver_or_salesman' => 'Kebede Customer Collector',
        'seal_no' => 'N/A',
    ], $this->picker);

    expect($sheet->dispatch_type)->toBe(DispatchSheet::TYPE_DEPOT_PICKUP);

    $allChecked = [
        'last_drop_first' => true,
        'load_equals_pick_list' => true,
        'seal_applied' => true,
        'vehicle_clean_tarp_secure' => true,
        'gate_pass_issued' => true,
    ];

    // Customer's delivery-note signature replaces driver's
    $sheet = $dispatchSvc->completeJointLoadAndSignoff(
        sheet: $sheet,
        checklistAnswers: $allChecked,
        storekeeper: $this->storekeeper,
        storekeeperSecret: 'secret123',
        driverOrCustomerName: 'Kebede Customer Collector',
    );

    $sheet = $dispatchSvc->dispatch($sheet, $this->dispatcher, consumeReservations: false);
    expect($sheet->status)->toBe(DispatchSheet::STATUS_DISPATCHED);
    expect(DB::table('document_signoffs')->where('document_id', $sheet->id)->where('document_type', DispatchSheet::class)->count())->toBe(2);
    Event::assertNotDispatched(VanLoadReleased::class);
});
