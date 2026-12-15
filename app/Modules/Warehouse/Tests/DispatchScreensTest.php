<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Filament\Pages\GatePassHistoryPage;
use App\Modules\Warehouse\Filament\Resources\DispatchSheetResource;
use App\Modules\Warehouse\Filament\Resources\PickListResource;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\PickList;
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
        WarehouseLayoutSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $pickerRoleId = (int) DB::table('roles')->where('name', 'Picker/Checker/Loader')->value('id');
    $skRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $secRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->picker = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->security = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->picker->id, 'role_id' => $pickerRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $skRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->security->id, 'role_id' => $secRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $location = Location::withoutGlobalScopes()->where('branch_id', $this->sha->id)->firstOrFail();
    $batch = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'SCR-COKE-1',
        'production_date' => '2026-11-01',
        'expiry_date' => '2027-06-01',
        'status' => 'active',
    ]);

    app(StockServiceContract::class)->receive(
        $this->cokeRgbId,
        $batch->id,
        $location->id,
        240,
        StockStatus::AVAILABLE,
        new StockDocumentRef('opening_stock', 1, 'OP-SCR-1', $this->gm->id, 'Opening stock'),
    );
});

test('Field PWA pick, verify, and load endpoints work with idempotency and Filament screens enforce access', function (): void {
    /** @var PickListServiceContract $pickSvc */
    $pickSvc = app(PickListServiceContract::class);

    $pickList = $pickSvc->createPickList(
        branchId: $this->sha->id,
        sourceType: PickList::SOURCE_VAN_LOAD,
        sourceId: 404,
        items: [['product_id' => $this->cokeRgbId, 'qty_units' => 96, 'drop_sequence' => 2]],
        creator: $this->gm,
        truckRouteRef: 'VAN-02',
    );
    $lineId = $pickList->lines->firstOrFail()->id;

    // 1. Picker lists & submits pick with idempotency key
    Sanctum::actingAs($this->picker);
    $this->getJson('/api/field/v1/pick-lists?branch_id='.$this->sha->id.'&status=created')
        ->assertOk()
        ->assertJsonPath('data.0.pick_no', $pickList->pick_no);

    $pickKey = (string) Str::uuid();
    $pickPayload = [
        'lines' => [[
            'line_id' => $lineId,
            'picked_units' => 72,
            'short_reason' => 'S',
        ]],
    ];

    $r1 = $this->postJson("/api/field/v1/pick-lists/{$pickList->id}/pick", $pickPayload, ['Idempotency-Key' => $pickKey])->assertOk();
    $r2 = $this->postJson("/api/field/v1/pick-lists/{$pickList->id}/pick", $pickPayload, ['Idempotency-Key' => $pickKey])->assertOk();
    expect($r1->json('data.status'))->toBe('picked');
    expect($r2->json('data.status'))->toBe('picked');

    // 2. Checker (Storekeeper) verifies
    Sanctum::actingAs($this->storekeeper);
    $this->postJson("/api/field/v1/pick-lists/{$pickList->id}/verify", [
        'lines' => [['line_id' => $lineId, 'verified_units' => 72]],
    ], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()
        ->assertJsonPath('data.status', 'verified');

    // 3. Loader marks loaded
    Sanctum::actingAs($this->picker);
    $this->postJson("/api/field/v1/pick-lists/{$pickList->id}/load", [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()
        ->assertJsonPath('data.status', 'loaded');

    // 4. Filament back-office screens
    $this->actingAs($this->storekeeper);
    expect(PickListResource::canAccess())->toBeTrue();
    expect(DispatchSheetResource::canAccess())->toBeTrue();
    expect(GatePassHistoryPage::canAccess())->toBeTrue();

    $this->actingAs($this->security);
    expect(GatePassHistoryPage::canAccess())->toBeTrue();
});
