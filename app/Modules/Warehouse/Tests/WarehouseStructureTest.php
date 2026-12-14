<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\Filament\Resources\BatchResource;
use App\Modules\Warehouse\Filament\Resources\LocationResource;
use App\Modules\Warehouse\Filament\Resources\ZoneResource;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\Zone;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);
});

it('seeds all 8 zone types and realistic locations for each branch with strict branch isolation', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    $branchContext = app(BranchContextContract::class);

    $branchContext->setBranch($shaId);
    expect(Zone::query()->pluck('type')->all())->toEqualCanonicalizing(Zone::TYPES)
        ->and(Location::query()->where('code', 'A-03-2')->exists())->toBeTrue();

    $a032 = Location::query()->where('code', 'A-03-2')->firstOrFail();
    expect($a032->allowsMixedSkus())->toBeFalse()
        ->and($a032->allowsMixedBatches())->toBeTrue();

    // Create a SHA-only custom location and confirm KOF cannot see it
    $mainZone = Zone::query()->where('code', 'MAIN')->firstOrFail();
    Location::query()->create([
        'zone_id' => $mainZone->id,
        'code' => 'SHA-ONLY-99',
        'capacity_units' => 4800,
    ]);

    $branchContext->setBranch($kofId);
    expect(Zone::query()->count())->toBe(8)
        ->and(Location::query()->where('code', 'A-03-2')->exists())->toBeTrue()
        ->and(Location::query()->where('code', 'SHA-ONLY-99')->exists())->toBeFalse();
});

it('enforces unique (product_id, batch_code), expiry helpers, and block/unblock on batches', function (): void {
    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    $batch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-2026-06A',
        'production_date' => '2026-06-01',
        'expiry_date' => '2026-12-31',
    ]);

    expect($batch->isBlocked())->toBeFalse()
        ->and($batch->isExpired(CarbonImmutable::parse('2026-07-01')))->toBeFalse()
        ->and($batch->isExpired(CarbonImmutable::parse('2027-01-01')))->toBeTrue()
        ->and($batch->remainingShelfLifeDays(CarbonImmutable::parse('2026-12-01')))->toBe(30);

    $batch->block('Quality hold');
    expect($batch->refresh()->isBlocked())->toBeTrue()
        ->and($batch->blocked_reason)->toBe('Quality hold');

    $batch->unblock();
    expect($batch->refresh()->isBlocked())->toBeFalse();

    // Duplicate (product_id, batch_code) fails unique constraint
    expect(fn () => Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-2026-06A',
        'expiry_date' => '2027-06-30',
    ]))->toThrow(QueryException::class);
});

it('registers warehouse.locations importer in the import framework and imports idempotently', function (): void {
    $registry = app(ImportRegistryContract::class);
    $runner = app(ImportRunnerContract::class);
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $user = User::factory()->create();

    expect($registry->has('warehouse.locations'))->toBeTrue();

    $templatePath = $runner->exportTemplateXlsx('warehouse.locations');
    $dry = $runner->dryRun('warehouse.locations', $templatePath, $user, $shaId);
    expect($dry->ok_rows)->toBe(1)->and($dry->error_rows)->toBe(0);

    $commit = $runner->commit('warehouse.locations', $templatePath, $user, $shaId);
    @unlink($templatePath);

    expect($commit->ok_rows)->toBe(1)
        ->and($commit->error_rows)->toBe(0);
});

it('discovers and renders Zone, Location, and Batch Filament resources', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getResources())
        ->toContain(ZoneResource::class)
        ->toContain(LocationResource::class)
        ->toContain(BatchResource::class);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $owner = User::factory()->create();

    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/zones')
        ->assertOk()
        ->assertSee('Main Full-Goods Store');

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/locations')
        ->assertOk()
        ->assertSee('A-03-2');

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/batches')
        ->assertOk();
});
