<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\Filament\Resources\CountSessionResource;
use App\Modules\Warehouse\Jobs\RunScheduledCountPlannerJob;
use App\Modules\Warehouse\Models\CountSession;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);
});

it('plans daily spot counts (10+ fast movers + high-value SKUs), rotates weekly zones, enforces Finance/Quality witness on monthly full counts, and supports manual cycle/surprise counts', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $supervisorRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $qualityRoleId = (int) DB::table('roles')->where('name', 'Quality and Safety Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $supervisor = User::factory()->create();
    $storekeeper = User::factory()->create();
    $finance = User::factory()->create();
    $quality = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $supervisor->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $storekeeper->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $finance->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $quality->id, 'role_id' => $qualityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Ensure at least 12 active sellable SKUs exist, including 1 high-value SKU (>= 600 ETB)
    $exciseId = (int) DB::table('excise_classes')->value('id');
    $categoryId = (int) DB::table('product_categories')->value('id');
    $highValueProductId = null;
    for ($i = 1; $i <= 10; $i++) {
        $pId = (int) DB::table('products')->insertGetId([
            'code' => sprintf('SKU-SPOT-%02d', $i),
            'name' => "Spot Product {$i}",
            'brand' => 'Coca-Cola',
            'category_id' => $categoryId,
            'pack_size' => '300ml',
            'units_per_case' => 24,
            'uom' => 'case',
            'is_returnable' => false,
            'excise_class_id' => $exciseId,
            'shelf_life_days' => 180,
            'min_remaining_shelf_life_days' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $price = $i === 10 ? '950.0000' : '300.0000';
        if ($i === 10) {
            $highValueProductId = $pId;
        }

        DB::table('price_components')->insert([
            'product_id' => $pId,
            'bottler_unit_price' => $price,
            'service_charge_per_case' => '70.00',
            'effective_from' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $planner = app(CountPlannerContract::class);

    // 1. Daily spot count: >= 10 fast movers + high-value SKU included; system_units is strictly null
    $spot = $planner->planDailySpotCount($shaId, '2026-06-01', $supervisor);
    $spotProductIds = $spot->lines->pluck('product_id')->unique()->all();

    expect($spot->count_no)->toStartWith('SHA-CNT-')
        ->and($spot->type)->toBe(CountSession::TYPE_SPOT)
        ->and($spot->status)->toBe(CountSession::STATUS_PLANNED)
        ->and(count($spotProductIds))->toBeGreaterThanOrEqual(10)
        ->and($spotProductIds)->toContain($highValueProductId)
        ->and($spot->lines->every(static fn ($l): bool => $l->system_units === null))->toBeTrue();

    // Idempotent for same branch + date
    $spotAgain = $planner->planDailySpotCount($shaId, '2026-06-01', $supervisor);
    expect($spotAgain->id)->toBe($spot->id);

    // 2. Weekly section count rotates across zones
    $week1 = $planner->planWeeklySectionCount($shaId, '2026-06-01', $supervisor);
    $week2 = $planner->planWeeklySectionCount($shaId, '2026-06-08', $supervisor);
    expect($week1->type)->toBe(CountSession::TYPE_WEEKLY_SECTION)
        ->and($week1->zone_id)->not->toBeNull()
        ->and($week2->zone_id)->not->toBeNull()
        ->and($week2->zone_id)->not->toBe($week1->zone_id);

    // 3. Monthly full count rejects non-Finance/Quality witness (Storekeeper) and accepts Finance or Quality
    expect(fn () => $planner->planMonthlyFullCount($shaId, $storekeeper, '2026-06-30', $supervisor))
        ->toThrow(AuthorizationException::class);

    $monthlyFinance = $planner->planMonthlyFullCount($shaId, $finance, '2026-06-30', $supervisor);
    expect($monthlyFinance->type)->toBe(CountSession::TYPE_MONTHLY_FULL)
        ->and($monthlyFinance->witness_user_id)->toBe($finance->id);

    $monthlyQuality = $planner->planMonthlyFullCount($shaId, $quality, '2026-07-31', $supervisor);
    expect($monthlyQuality->witness_user_id)->toBe($quality->id);

    // 4. Manual cycle & surprise counts
    $surprise = $planner->createManualCount(
        branchId: $shaId,
        type: CountSession::TYPE_SURPRISE,
        plannedDate: '2026-06-05',
        zoneId: null,
        witness: $quality,
        productIds: [$highValueProductId],
        creator: $supervisor,
        notes: 'Random spot audit on high-value SKU',
    );
    expect($surprise->type)->toBe(CountSession::TYPE_SURPRISE)
        ->and($surprise->lines)->toHaveCount(1);

    // 5. Scheduled job runs across active branches
    (new RunScheduledCountPlannerJob('daily_spot', '2026-06-02'))->handle($planner);
    expect(CountSession::withoutGlobalScopes()->where('type', CountSession::TYPE_SPOT)->whereDate('planned_date', '2026-06-02')->count())
        ->toBeGreaterThanOrEqual(2);

    // 6. Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(CountSessionResource::class);
    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/count-sessions')
        ->assertOk()
        ->assertSee($spot->count_no);
});
