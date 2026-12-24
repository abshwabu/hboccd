<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\Filament\Resources\LocationResource\Pages\CreateLocation;
use App\Support\CodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('CodeGenerator generates uppercase slugified codes, enforces max length, and suffixes duplicates', function (): void {
    $this->seed(BranchSeeder::class);

    expect(CodeGenerator::fromName('Hawassa Main Depot', 40))
        ->toBe('HAWASSA-MAIN-DEPOT');

    expect(CodeGenerator::fromName('Seal Intact & Clean?', 64, null, 'key', '_', false))
        ->toBe('seal_intact_clean');

    $longCode = CodeGenerator::fromName('Very Long Branch Name That Exceeds Sixteen Chars', 16);
    expect(strlen($longCode))->toBeLessThanOrEqual(16);

    DB::table('branches')->insert([
        'code' => 'ADAMA-HUB',
        'name' => 'Adama Hub',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(CodeGenerator::fromName('Adama Hub', 16, 'branches'))
        ->toBe('ADAMA-HUB-2');
});

test('LocationResource live-generates code from zone, aisle, rack, and level while allowing manual edits', function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class, WarehouseLayoutSeeder::class]);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $owner = User::factory()->create();
    $roleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $roleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->actingAs($owner);

    $zoneId = (int) DB::table('zones')->where('branch_id', $shaId)->where('code', 'MAIN')->value('id');

    $lw = Livewire::test(CreateLocation::class)
        ->set('data.zone_id', $zoneId)
        ->assertSet('data.code', 'MAIN')
        ->set('data.aisle', 'C')
        ->assertSet('data.code', 'MAIN-C')
        ->set('data.rack', '04')
        ->assertSet('data.code', 'MAIN-C-04')
        ->set('data.level', '2')
        ->assertSet('data.code', 'MAIN-C-04-2');

    // Manual edit locks auto-generation so user custom code is preserved
    $lw->set('data.code', 'CUSTOM-BIN-9')
        ->set('data.level', '3')
        ->assertSet('data.code', 'CUSTOM-BIN-9');
});
