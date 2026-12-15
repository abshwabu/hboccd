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
use App\Modules\Van\Filament\Pages\VanSettlementPage;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripLoadLine;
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

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $vanRoleId = (int) DB::table('roles')->where('name', 'Salesman/Van driver')->value('id');
    $storeRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');

    $this->salesman = User::factory()->create();
    $this->storekeeper = User::factory()->create();
    $this->cashier = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->salesman->id, 'role_id' => $vanRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->storekeeper->id, 'role_id' => $storeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    $this->routeId = (int) DB::table('routes')->insertGetId([
        'branch_id' => $this->sha->id,
        'code' => 'RT-SHA-PWA',
        'name' => 'PWA Route',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->trip = Trip::withoutGlobalScopes()->create([
        'trip_no' => 'VL-SHA-2026-000501',
        'branch_id' => $this->sha->id,
        'trip_type' => Trip::TYPE_VAN,
        'vehicle' => 'OR-3-VAN-88',
        'salesman_id' => $this->salesman->id,
        'route_id' => $this->routeId,
        'trip_date' => '2026-12-15',
        'status' => Trip::STATUS_RELEASED,
    ]);

    TripLoadLine::query()->create([
        'trip_id' => $this->trip->id,
        'product_id' => $this->cokeRgbId,
        'opening_units' => 480,
    ]);
});

test('Field PWA van endpoints are idempotent by UUID and return server-wins conflict diffs', function (): void {
    Sanctum::actingAs($this->salesman);

    // 1. List trips
    $this->getJson('/api/field/v1/van/trips?branch_id='.$this->sha->id.'&mine_only=1')
        ->assertOk()
        ->assertJsonPath('data.0.trip_no', 'VL-SHA-2026-000501');

    // 2. Confirm opening with conflicting client qty -> server wins & reports conflict
    $openUuid = Str::uuid()->toString();
    $this->postJson("/api/field/v1/van/trips/{$this->trip->id}/confirm-opening", [
        'client_uuid' => $openUuid,
        'confirmed_units' => [['product_id' => $this->cokeRgbId, 'qty_units' => 456]],
    ])->assertOk()
        ->assertJsonPath('data.status', 'applied')
        ->assertJsonPath('data.data.conflicts.0.resolution', 'server_wins')
        ->assertJsonPath('data.data.conflicts.0.server_value', 480);

    // 3. Idempotent breakage by client_uuid
    $brkUuid = Str::uuid()->toString();
    $this->postJson("/api/field/v1/van/trips/{$this->trip->id}/breakage", [
        'client_uuid' => $brkUuid,
        'product_id' => $this->cokeRgbId,
        'qty' => 24,
        'reason' => 'Road bump',
        'photo' => 'captures/brk.jpg',
    ])->assertOk();

    // Replay same UUID -> does not duplicate breakage
    $this->postJson("/api/field/v1/van/trips/{$this->trip->id}/breakage", [
        'client_uuid' => $brkUuid,
        'product_id' => $this->cokeRgbId,
        'qty' => 24,
        'reason' => 'Road bump',
        'photo' => 'captures/brk.jpg',
    ])->assertOk()
        ->assertJsonPath('data.status', 'duplicate');

    expect(DB::table('trip_breakages')->where('trip_id', $this->trip->id)->count())->toBe(1);

    // 4. Expense entry
    $this->postJson("/api/field/v1/van/trips/{$this->trip->id}/expense", [
        'client_uuid' => Str::uuid()->toString(),
        'category' => 'fuel',
        'amount' => '250.00',
        'receipt_photo' => 'captures/fuel.jpg',
    ])->assertOk();

    // 5. Storekeeper submits return count with stale client expected_cash -> server wins & shows diff
    Sanctum::actingAs($this->storekeeper);
    $this->postJson("/api/field/v1/van/trips/{$this->trip->id}/return-count", [
        'client_uuid' => Str::uuid()->toString(),
        'full_goods' => [['product_id' => $this->cokeRgbId, 'counted_units' => 216]],
        'empties' => [['returnable_item_id' => $this->crateItemId, 'condition' => 'good', 'counted_qty' => 10]],
        'client_expected_totals' => ['expected_cash' => '1.00'],
    ])->assertOk()
        ->assertJsonPath('data.data.conflicts.0.field', 'expected_cash')
        ->assertJsonPath('data.data.conflicts.0.resolution', 'server_wins');

    // 6. Salesman sign-off
    Sanctum::actingAs($this->salesman);
    $this->postJson("/api/field/v1/van/trips/{$this->trip->id}/sign", [
        'client_uuid' => Str::uuid()->toString(),
    ])->assertOk()
        ->assertJsonPath('data.data.signed_by_user_id', $this->salesman->id);
});

test('Cashier back-office VanSettlementPage is accessible to Cashier and computes line-by-line breakdown', function (): void {
    $this->actingAs($this->cashier);

    expect(VanSettlementPage::canAccess())->toBeTrue();

    $page = new VanSettlementPage;
    $page->mount();

    expect($page->selectedTripId)->toBe($this->trip->id);
    $breakdown = $page->getBreakdownProperty();
    expect($breakdown)->not->toBeNull();
    expect($breakdown['expected']['sold_by_sku'])->toHaveCount(1);
});
