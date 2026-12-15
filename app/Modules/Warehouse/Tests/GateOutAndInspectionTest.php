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
use App\Modules\Warehouse\Models\PickList;
use App\Modules\Warehouse\Services\DefaultVehicleInspectionGate;
use App\Modules\Warehouse\Services\RealDispatchGateway;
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
        WarehouseLayoutSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $pickerRoleId = (int) DB::table('roles')->where('name', 'Picker/Checker/Loader')->value('id');
    $skRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $dispRoleId = (int) DB::table('roles')->where('name', 'Dispatcher')->value('id');
    $secRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->picker = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->storekeeper = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->dispatcher = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->security = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->clerk = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->opsManager = User::factory()->create(['password' => bcrypt('secret123')]);
    $this->gm = User::factory()->create(['password' => bcrypt('secret123')]);

    DB::table('role_assignments')->insert([
        ['user_id' => $this->picker->id, 'role_id' => $pickerRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $skRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->dispatcher->id, 'role_id' => $dispRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->security->id, 'role_id' => $secRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->clerk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->opsManager->id, 'role_id' => $opsRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $location = Location::withoutGlobalScopes()->where('branch_id', $this->sha->id)->firstOrFail();
    $batch = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'GATE-COKE-1',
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
        new StockDocumentRef('opening_stock', 1, 'OP-GT-1', $this->gm->id, 'Opening stock'),
    );
});

test('pre-trip inspection gate and security mismatch block gate-out, while passing PWA gate-out issues stock and dispatches SaleReleased', function (): void {
    Event::fake([SaleReleased::class]);

    expect(app(DispatchGateway::class))->toBeInstanceOf(RealDispatchGateway::class);
    expect(app(VehicleInspectionGate::class))->toBeInstanceOf(DefaultVehicleInspectionGate::class);

    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);
    /** @var DispatchSheetServiceContract $dispatchSvc */
    $dispatchSvc = app(DispatchSheetServiceContract::class);
    /** @var DispatchGateway $gateway */
    $gateway = app(DispatchGateway::class);
    /** @var StockServiceContract $stock */
    $stock = app(StockServiceContract::class);

    $customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-GT-01',
        'name' => 'Gate Out Customer',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '100000.00',
    ]);

    // Reserve 5 cases (120 units) on depot order
    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 5]],
        clerk: $this->clerk,
    );
    $sales->createInvoice($order, 'FS-GT-01', '0.00', $this->clerk);

    // Pick -> Verify -> DispatchSheet -> Sign-off -> Issue Gate Pass
    $pickList = $pickSvc->createPickList($this->sha->id, PickList::SOURCE_SALES_ORDER, $order->id, $order->reservation_allocations ?? [], $this->dispatcher);
    $lineId = $pickList->lines->firstOrFail()->id;
    $pickList = $pickSvc->submitPick($pickList, [['line_id' => $lineId, 'picked_units' => 120]], $this->picker);
    $pickList = $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 120]], $this->storekeeper);

    $sheet = $dispatchSvc->createFromPickList($pickList, [
        'vehicle_id' => 'AA-3-99001',
        'driver_or_salesman' => 'Bekele Driver',
        'seal_no' => 'SEAL-100',
    ], $this->picker);

    $sheet = $dispatchSvc->completeJointLoadAndSignoff(
        sheet: $sheet,
        checklistAnswers: [
            'last_drop_first' => true,
            'load_equals_pick_list' => true,
            'seal_applied' => true,
            'vehicle_clean_tarp_secure' => true,
            'gate_pass_issued' => true,
        ],
        storekeeper: $this->storekeeper,
        storekeeperSecret: 'secret123',
        driverOrCustomerName: 'Bekele Driver',
    );

    $pass = $gateway->issueGatePass($this->sha->id, $sheet->id, $this->dispatcher);
    expect($pass->qrToken)->toStartWith('GPQR-');

    // 1. Gate-out blocked when pre-trip inspection has NOT passed
    expect(fn () => $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'AA-3-99001',
        'driver' => 'Bekele Driver',
        'load_matched' => true,
        'odometer_out' => 45200,
    ], $this->security))->toThrow(DomainException::class);

    // 2. Failed inspection (brakes = false) still blocks gate-out
    Sanctum::actingAs($this->security);
    $this->getJson("/api/field/v1/gate-passes/{$pass->qrToken}")
        ->assertOk()
        ->assertJsonPath('data.pass_no', $pass->passNo);

    $this->postJson("/api/field/v1/gate-passes/{$pass->qrToken}/inspection", [
        'answers' => [
            'tyres' => true,
            'lights' => true,
            'brakes' => false,
            'tarp' => true,
            'fuel' => true,
            'cleanliness' => true,
        ],
    ])->assertOk()->assertJsonPath('data.is_complete', false);

    expect(fn () => $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'AA-3-99001',
        'driver' => 'Bekele Driver',
        'load_matched' => true,
        'odometer_out' => 45200,
    ], $this->security))->toThrow(DomainException::class);

    // 3. Passing inspection -> mismatch in vehicle plate blocks gate-out AND raises alert
    $this->postJson("/api/field/v1/gate-passes/{$pass->qrToken}/inspection", [
        'answers' => [
            'tyres' => true,
            'lights' => true,
            'brakes' => true,
            'tarp' => true,
            'fuel' => true,
            'cleanliness' => true,
        ],
    ])->assertOk()->assertJsonPath('data.is_complete', true);

    expect(fn () => $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'WRONG-PLATE',
        'driver' => 'Bekele Driver',
        'load_matched' => true,
        'odometer_out' => 45200,
    ], $this->security))->toThrow(DomainException::class);

    // Alert notification was created for Operations Manager / GM
    expect(DB::table('notifications')->count())->toBeGreaterThanOrEqual(1);

    // 4. Matching gate-out via idempotent PWA API releases vehicle, issues reserved stock, marks order released, dispatches SaleReleased
    $key = (string) Str::uuid();
    $resp = $this->postJson("/api/field/v1/gate-passes/{$pass->qrToken}/gate-out", [
        'vehicle_plate' => 'AA-3-99001',
        'driver' => 'Bekele Driver',
        'load_matched' => true,
        'odometer_out' => 45200,
    ], ['Idempotency-Key' => $key])->assertOk();

    expect($resp->json('data.status'))->toBe('exited');
    expect($resp->json('data.odometer_out'))->toBe(45200);

    // Reserved stock issued (0 reserved remaining) and sales order marked released
    expect($stock->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::RESERVED))->toBe(0);
    expect(DB::table('sales_orders')->where('id', $order->id)->value('status'))->toBe('released');
    Event::assertDispatched(SaleReleased::class);

    // Record return odometer
    $returned = $gateway->recordGateReturn($pass->passNo, 45310, $this->security);
    expect($returned->odometerIn)->toBe(45310);
});

test('van load gate-out dispatches VanLoadReleased after passing inspection and security match', function (): void {
    Event::fake([VanLoadReleased::class]);

    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);
    /** @var DispatchSheetServiceContract $dispatchSvc */
    $dispatchSvc = app(DispatchSheetServiceContract::class);
    /** @var DispatchGateway $gateway */
    $gateway = app(DispatchGateway::class);
    /** @var VehicleInspectionGate $inspection */
    $inspection = app(VehicleInspectionGate::class);

    $pickList = $pickSvc->createPickList($this->sha->id, PickList::SOURCE_VAN_LOAD, 707, [['product_id' => $this->cokeRgbId, 'qty_units' => 120]], $this->dispatcher);
    $lineId = $pickList->lines->firstOrFail()->id;
    $pickList = $pickSvc->submitPick($pickList, [['line_id' => $lineId, 'picked_units' => 120]], $this->picker);
    $pickList = $pickSvc->verifyPick($pickList, [['line_id' => $lineId, 'verified_units' => 120]], $this->storekeeper);

    $sheet = $dispatchSvc->createFromPickList($pickList, [
        'vehicle_id' => 'OR-3-VAN-77',
        'driver_or_salesman' => 'Chala Van Salesman',
    ], $this->picker);

    $sheet = $dispatchSvc->completeJointLoadAndSignoff(
        sheet: $sheet,
        checklistAnswers: [
            'last_drop_first' => true,
            'load_equals_pick_list' => true,
            'seal_applied' => true,
            'vehicle_clean_tarp_secure' => true,
            'gate_pass_issued' => true,
        ],
        storekeeper: $this->storekeeper,
        storekeeperSecret: 'secret123',
        driverOrCustomerName: 'Chala Van Salesman',
    );

    $pass = $gateway->issueGatePass($this->sha->id, $sheet->id, $this->dispatcher);
    $inspection->inspect($this->sha->id, $sheet->id, [
        'tyres' => true,
        'lights' => true,
        'brakes' => true,
        'tarp' => true,
        'fuel' => true,
        'cleanliness' => true,
    ], $this->security);

    $released = $gateway->gateOut($pass->qrToken, [
        'vehicle_plate' => 'OR-3-VAN-77',
        'driver' => 'Chala Van Salesman',
        'load_matched' => true,
        'odometer_out' => 12500,
    ], $this->security);

    expect($released->status)->toBe('exited');
    Event::assertDispatched(VanLoadReleased::class);
});
