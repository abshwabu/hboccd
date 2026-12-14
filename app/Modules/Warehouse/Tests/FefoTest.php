<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\FefoGuardContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\FefoOverride;
use App\Modules\Warehouse\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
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

it('allocates in strict FEFO order: earliest expiry, then oldest receipt, then lowest pick_priority, skipping expired/blocked and honouring reserved stock', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $user = User::factory()->create();
    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    $locPrio10 = Location::query()->where('code', 'A-01-1')->firstOrFail(); // pick_priority = 10
    $locPrio20 = Location::query()->where('code', 'A-01-2')->firstOrFail(); // pick_priority = 20

    $expired = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'EXP-1', 'expiry_date' => '2026-05-01']);
    $blocked = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'BLK-1', 'expiry_date' => '2026-07-01', 'blocked_at' => now(), 'blocked_reason' => 'Hold']);
    $earliest = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'EARLY-1', 'expiry_date' => '2026-08-01']);
    $tieExpiryA = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'TIE-A', 'expiry_date' => '2026-09-01']);
    $tieExpiryB = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'TIE-B', 'expiry_date' => '2026-09-01']);

    $stock = app(StockServiceContract::class);
    $t1 = CarbonImmutable::parse('2026-05-10 08:00:00');
    $t2 = CarbonImmutable::parse('2026-05-12 08:00:00');

    // Receive expired & blocked (must be skipped)
    $stock->receive($productId, $expired->id, $locPrio10->id, 100, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1', $user->id, null, $t1));
    $stock->receive($productId, $blocked->id, $locPrio10->id, 100, StockStatus::AVAILABLE, new StockDocumentRef('grn', 2, 'GRN-2', $user->id, null, $t1));

    // Earliest expiry: 48 units available, 24 already reserved -> only 24 left available
    $stock->receive($productId, $earliest->id, $locPrio20->id, 48, StockStatus::AVAILABLE, new StockDocumentRef('grn', 3, 'GRN-3', $user->id, null, $t2));
    $stock->changeStatus($productId, $earliest->id, $locPrio20->id, StockStatus::AVAILABLE, StockStatus::RESERVED, 24, new StockDocumentRef('so', 99, 'SO-99', $user->id));

    // Same expiry 2026-09-01: TIE-B received earlier (t1) at prio20 beats TIE-A received later (t2) at prio10
    $stock->receive($productId, $tieExpiryB->id, $locPrio20->id, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 4, 'GRN-4', $user->id, null, $t1));
    // Same expiry & same receipt t2: prio10 beats prio20
    $stock->receive($productId, $tieExpiryA->id, $locPrio20->id, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 5, 'GRN-5', $user->id, null, $t2));
    $stock->receive($productId, $tieExpiryA->id, $locPrio10->id, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 6, 'GRN-6', $user->id, null, $t2));

    $lines = app(FefoAllocatorContract::class)->allocate($productId, 80, $shaId, [
        'as_of' => CarbonImmutable::parse('2026-06-01'),
    ]);

    expect($lines)->toHaveCount(4)
        // 1. Earliest expiry (24 available; 24 reserved honoured)
        ->and($lines[0]->batchCode)->toBe('EARLY-1')->and($lines[0]->qtyUnits)->toBe(24)
        // 2. Oldest receipt among 2026-09-01 batches
        ->and($lines[1]->batchCode)->toBe('TIE-B')->and($lines[1]->qtyUnits)->toBe(24)
        // 3. Same expiry & receipt, lower pick_priority (10 before 20)
        ->and($lines[2]->batchCode)->toBe('TIE-A')->and($lines[2]->locationCode)->toBe('A-01-1')->and($lines[2]->qtyUnits)->toBe(24)
        // 4. Remaining 8 from prio 20
        ->and($lines[3]->batchCode)->toBe('TIE-A')->and($lines[3]->locationCode)->toBe('A-01-2')->and($lines[3]->qtyUnits)->toBe(8);
});

it('blocks releasing a newer batch while an older batch is available unless supervisor overrides with permission, audit, and KPI tracking', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $supervisorRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $pickerRoleId = (int) DB::table('roles')->where('name', 'Picker/Checker/Loader')->value('id');

    $supervisor = User::factory()->create();
    $picker = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $supervisor->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $picker->id, 'role_id' => $pickerRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $loc = Location::query()->where('code', 'A-01-1')->firstOrFail();

    $expiredBatch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'LOT-EXP', 'expiry_date' => '2026-01-01']);
    $olderBatch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'LOT-OLD', 'expiry_date' => '2026-08-01']);
    $newerBatch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'LOT-NEW', 'expiry_date' => '2026-11-01']);

    $stock = app(StockServiceContract::class);
    $stock->receive($productId, $olderBatch->id, $loc->id, 48, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1', $supervisor->id));
    $stock->receive($productId, $newerBatch->id, $loc->id, 48, StockStatus::AVAILABLE, new StockDocumentRef('grn', 2, 'GRN-2', $supervisor->id));

    $guard = app(FefoGuardContract::class);
    $asOf = CarbonImmutable::parse('2026-06-01');

    // Releasing oldest batch passes with no override
    expect($guard->assertRelease($shaId, $olderBatch->id, 24, null, null, null, null, $asOf))->toBeNull();

    // Releasing expired batch is ALWAYS refused even with supervisor override
    expect(fn () => $guard->assertRelease($shaId, $expiredBatch->id, 24, $supervisor, 'Urgent', null, null, $asOf))
        ->toThrow(DomainException::class);

    // Releasing newer batch without override is refused
    expect(fn () => $guard->assertRelease($shaId, $newerBatch->id, 24, null, null, null, null, $asOf))
        ->toThrow(DomainException::class);

    // Picker without warehouse.stock.approve cannot override
    expect(fn () => $guard->assertRelease($shaId, $newerBatch->id, 24, $picker, 'Customer requested fresher date', null, null, $asOf))
        ->toThrow(AuthorizationException::class);

    // Supervisor with warehouse.stock.approve and reason succeeds, audits, and counts toward FEFO KPI
    $override = $guard->assertRelease($shaId, $newerBatch->id, 24, $supervisor, 'Export customer shelf-life contract', 'sales_order', 55, $asOf);
    expect($override)->toBeInstanceOf(FefoOverride::class)
        ->and($override?->older_batch_id)->toBe($olderBatch->id)
        ->and($override?->released_batch_id)->toBe($newerBatch->id)
        ->and(DB::table('audit_logs')->where('auditable_type', FefoOverride::class)->where('auditable_id', $override?->id)->count())->toBe(1);

    // Issue 2 releases at $asOf so compliance KPI = (2 - 1) / 2 = 50.00%
    $stock->issue($productId, $olderBatch->id, $loc->id, 24, new StockDocumentRef('sales_invoice', 1, 'INV-1', $supervisor->id, null, $asOf));
    $stock->issue($productId, $newerBatch->id, $loc->id, 24, new StockDocumentRef('sales_invoice', 2, 'INV-2', $supervisor->id, null, $asOf));

    $kpi = $guard->complianceSummary($shaId, $asOf->subDay(), CarbonImmutable::now()->addDay());
    expect($kpi['total_releases'])->toBe(2)
        ->and($kpi['override_count'])->toBe(1)
        ->and($kpi['compliance_pct'])->toBe('50.00');
});
