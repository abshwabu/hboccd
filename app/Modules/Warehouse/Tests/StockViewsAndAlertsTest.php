<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Filament\Pages\LiveStockPage;
use App\Modules\Warehouse\Filament\Pages\StockLedgerPage;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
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

it('queries stock by SKU, batch, location, status, near-expiry, belowMin, and aboveMax with Qty cases+loose formatting', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $user = User::factory()->create();
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');
    $loc = Location::query()->where('code', 'A-01-1')->firstOrFail();

    // Configure min/max levels: Coke min=240 (10 cs), max=480 (20 cs); Fanta min=24 (1 cs), max=48 (2 cs)
    DB::table('product_branch_levels')->insert([
        ['product_id' => $cokeId, 'branch_id' => $shaId, 'min_level_units' => 240, 'max_level_units' => 480, 'created_at' => now(), 'updated_at' => now()],
        ['product_id' => $fantaId, 'branch_id' => $shaId, 'min_level_units' => 24, 'max_level_units' => 48, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $nearExpiryBatch = Batch::query()->create(['product_id' => $cokeId, 'batch_code' => 'NEAR-15', 'expiry_date' => '2026-06-15']);
    $freshBatch = Batch::query()->create(['product_id' => $fantaId, 'batch_code' => 'FRESH-1', 'expiry_date' => '2027-06-01']);

    $stock = app(StockServiceContract::class);
    // Coke: 5 cases + 7 loose = 127 units (< min 240 -> belowMin)
    $stock->receive($cokeId, $nearExpiryBatch->id, $loc->id, 127, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'SHA-GRN-1', $user->id));
    // Fanta: 72 units (> max 48 -> aboveMax)
    $stock->receive($fantaId, $freshBatch->id, $loc->id, 72, StockStatus::AVAILABLE, new StockDocumentRef('grn', 2, 'SHA-GRN-2', $user->id));

    $queries = app(StockQueryServiceContract::class);

    $bySku = collect($queries->bySku($shaId))->keyBy('product_code');
    expect($bySku['COKE-300-CR-24RB']['qty_display'])->toBe('5 cs + 7 u')
        ->and($bySku['FANTA-300-CR-24RB']['qty_display'])->toBe('3 cs');

    expect($queries->byBatch($shaId))->toHaveCount(2)
        ->and($queries->byLocation($shaId))->toHaveCount(2)
        ->and($queries->byStatus($shaId))->toHaveCount(2);

    $near = $queries->stockNearExpiry(30, $shaId, CarbonImmutable::parse('2026-06-01'));
    expect($near)->toHaveCount(1)
        ->and($near[0]['batch_code'])->toBe('NEAR-15')
        ->and($near[0]['days_remaining'])->toBe(14)
        ->and($near[0]['qty_display'])->toBe('5 cs + 7 u');

    $low = $queries->belowMin($shaId);
    expect($low)->toHaveCount(1)
        ->and($low[0]['product_code'])->toBe('COKE-300-CR-24RB')
        ->and($low[0]['flag'])->toBe('low');

    $over = $queries->aboveMax($shaId);
    expect($over)->toHaveCount(1)
        ->and($over[0]['product_code'])->toBe('FANTA-300-CR-24RB')
        ->and($over[0]['flag'])->toBe('over');
});

it('registers warehouse.opening_stock importer, imports idempotently through StockService, and renders LiveStockPage and StockLedgerPage', function (): void {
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

    expect(app(ImportRegistryContract::class)->has('warehouse.opening_stock'))->toBeTrue();

    $runner = app(ImportRunnerContract::class);
    $template = $runner->exportTemplateXlsx('warehouse.opening_stock');

    // Commit twice -> 100 cases (2,400 units), idempotent on second run
    $run1 = $runner->commit('warehouse.opening_stock', $template, $owner, $shaId);
    $run2 = $runner->commit('warehouse.opening_stock', $template, $owner, $shaId);
    @unlink($template);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    expect($run1->ok_rows)->toBe(1)
        ->and($run2->ok_rows)->toBe(1)
        ->and(app(StockServiceContract::class)->balanceUnits($shaId, $cokeId, StockStatus::AVAILABLE))->toBe(2400)
        ->and(app(StockLedgerVerifier::class)->verify($shaId))->toBe([]);

    // Filament pages discovered and render with cases + loose display
    $panel = Filament::getPanel('admin');
    expect($panel->getPages())
        ->toContain(LiveStockPage::class)
        ->toContain(StockLedgerPage::class);

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/live-stock')
        ->assertOk()
        ->assertSee('COKE-300-CR-24RB')
        ->assertSee('100 cs');

    $this->actingAs($owner)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/stock-ledger')
        ->assertOk()
        ->assertSee('COKE-300-CR-24RB')
        ->assertSee('100 cs');
});
