<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Warehouse\Filament\Pages\WarehouseProductsPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('storekeeper can access Warehouse Products, add and deduct stock, and sees user name, initials avatar, and notification refresh in topbar', function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $storekeeper = User::factory()->create([
        'name' => 'Bekele Storekeeper',
        'last_login_at' => now(),
    ]);
    $storekeeper->branches()->attach($sha->id, ['is_default' => true]);
    DB::table('role_assignments')->insert([
        'user_id' => $storekeeper->id,
        'role_id' => $storekeeperRoleId,
        'branch_id' => $sha->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Initials SVG avatar works with no external URL
    $avatarUrl = $storekeeper->getFilamentAvatarUrl();
    expect($avatarUrl)->toStartWith('data:image/svg+xml;base64,');
    $decodedSvg = base64_decode(substr((string) $avatarUrl, strlen('data:image/svg+xml;base64,')));
    expect($decodedSvg)->toContain('>B<');

    // Seed a product & warehouse location in SHA
    $catId = (int) DB::table('product_categories')->insertGetId([
        'name' => 'Soft Drinks',
        'type' => 'full_goods',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $exciseId = (int) DB::table('excise_classes')->insertGetId([
        'code' => 'SOFT_DRINK',
        'name' => 'Soft Drink',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $productId = (int) DB::table('products')->insertGetId([
        'code' => 'COKE-300-WH',
        'name' => 'Coca-Cola 300ml',
        'brand' => 'Coca-Cola',
        'category_id' => $catId,
        'pack_size' => '300ml x 24',
        'units_per_case' => 24,
        'uom' => 'case',
        'is_returnable' => true,
        'excise_class_id' => $exciseId,
        'shelf_life_days' => 180,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $zoneId = (int) DB::table('zones')->insertGetId([
        'branch_id' => $sha->id,
        'code' => 'Z-WH-PROD',
        'name' => 'Main Bay',
        'type' => 'main',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $locationId = (int) DB::table('locations')->insertGetId([
        'branch_id' => $sha->id,
        'zone_id' => $zoneId,
        'code' => 'LOC-WH-01',
        'status' => 'active',
        'pick_priority' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 2. Storekeeper accesses /admin/warehouse-products & sees topbar name + refresh button
    $this->actingAs($storekeeper);
    $this->get('/admin/warehouse-products')
        ->assertSuccessful()
        ->assertSee('Bekele Storekeeper')
        ->assertSee('Refresh notifications')
        ->assertSee('Coca-Cola 300ml');

    // 3. Add 10 cases (240 units) via addStock modal action
    Livewire::test(WarehouseProductsPage::class)
        ->callAction('addStock', [
            'product_id' => $productId,
            'location_id' => $locationId,
            'qty_cases' => 10,
            'batch_code' => 'WH-TEST-01',
            'expiry_date' => now()->addMonths(6)->toDateString(),
            'reason' => 'Opening stock intake',
        ])
        ->assertHasNoActionErrors();

    $afterAdd = (int) DB::table('stock_balances')
        ->where('branch_id', $sha->id)
        ->where('product_id', $productId)
        ->where('status', 'available')
        ->sum('quantity_units');
    expect($afterAdd)->toBe(240);

    // 4. Deduct 3 cases (72 units) via deductStock modal action
    Livewire::test(WarehouseProductsPage::class)
        ->callAction('deductStock', [
            'product_id' => $productId,
            'qty_cases' => 3,
            'reason' => 'Damaged during stacking',
        ])
        ->assertHasNoActionErrors();

    $afterDeduct = (int) DB::table('stock_balances')
        ->where('branch_id', $sha->id)
        ->where('product_id', $productId)
        ->where('status', 'available')
        ->sum('quantity_units');
    expect($afterDeduct)->toBe(168);
});
