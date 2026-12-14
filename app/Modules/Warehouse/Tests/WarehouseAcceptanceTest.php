<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\FefoGuardContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\FefoOverride;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockBalance;
use App\Modules\Warehouse\Models\StockTransfer;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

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

it('allows exactly one of two parallel processes issuing the last 10 cases to succeed and never goes negative', function (): void {
    $dbPath = sys_get_temp_dir().'/hboccd_stock_race_'.uniqid().'.sqlite';
    touch($dbPath);

    try {
        $baseEnv = [
            'XDEBUG_MODE' => 'off',
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $dbPath,
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ];

        $setupScript = sprintf(
            'require %s; $app = require %s; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
            .'Illuminate\Support\Facades\DB::statement("PRAGMA journal_mode=WAL;"); '
            .'Illuminate\Support\Facades\DB::statement("PRAGMA busy_timeout=10000;"); '
            .'Illuminate\Support\Facades\Artisan::call("migrate", ["--force" => true]); '
            .'(new App\Modules\Core\Database\Seeders\BranchSeeder)->run(); '
            .'(new App\Modules\Core\Database\Seeders\SettingsSeeder)->run(); '
            .'(new App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder)->run(); '
            .'(new App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder)->run(); '
            .'$shaId = (int) Illuminate\Support\Facades\DB::table("branches")->where("code", "SHA")->value("id"); '
            .'$productId = (int) Illuminate\Support\Facades\DB::table("products")->where("code", "COKE-300-CR-24RB")->value("id"); '
            .'$locId = (int) Illuminate\Support\Facades\DB::table("locations")->where("branch_id", $shaId)->where("code", "A-01-1")->value("id"); '
            .'$batchId = (int) Illuminate\Support\Facades\DB::table("batches")->insertGetId(["product_id" => $productId, "batch_code" => "LOT-RACE-10CS", "expiry_date" => "2027-12-31", "created_at" => now(), "updated_at" => now()]); '
            .'app(App\Modules\Warehouse\Contracts\StockServiceContract::class)->receive($productId, $batchId, $locId, App\Support\Qty::fromCases(10, 24), App\Modules\Warehouse\DTOs\StockStatus::AVAILABLE, new App\Modules\Warehouse\DTOs\StockDocumentRef("grn", 1, "SHA-GRN-RACE", null)); '
            .'echo json_encode([$productId, $batchId, $locId]);',
            var_export(base_path('vendor/autoload.php'), true),
            var_export(base_path('bootstrap/app.php'), true),
        );

        $setup = new Process([PHP_BINARY, '-r', $setupScript], base_path(), $baseEnv);
        $setup->mustRun();
        /** @var array{0: int, 1: int, 2: int} $ids */
        $ids = json_decode(trim($setup->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        [$productId, $batchId, $locId] = $ids;

        $workerScript = sprintf(
            'require %s; $app = require %s; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
            .'Illuminate\Support\Facades\DB::statement("PRAGMA busy_timeout=10000;"); '
            .'try { '
            .'app(App\Modules\Warehouse\Contracts\StockServiceContract::class)->issue(%d, %d, %d, 240, new App\Modules\Warehouse\DTOs\StockDocumentRef("sales_invoice", (int) $argv[1], "RACE-" . $argv[1], null)); '
            .'echo "OK"; '
            .'} catch (Throwable $e) { echo "FAIL:" . $e->getMessage(); exit(1); }',
            var_export(base_path('vendor/autoload.php'), true),
            var_export(base_path('bootstrap/app.php'), true),
            $productId,
            $batchId,
            $locId,
        );

        $p1 = new Process([PHP_BINARY, '-r', $workerScript, '1'], base_path(), $baseEnv);
        $p2 = new Process([PHP_BINARY, '-r', $workerScript, '2'], base_path(), $baseEnv);

        $p1->start();
        $p2->start();
        $p1->wait();
        $p2->wait();

        $successes = ($p1->isSuccessful() ? 1 : 0) + ($p2->isSuccessful() ? 1 : 0);
        $failures = (! $p1->isSuccessful() ? 1 : 0) + (! $p2->isSuccessful() ? 1 : 0);

        expect($successes)->toBe(1)
            ->and($failures)->toBe(1);

        // Verify final balance is exactly 0 (never negative) and matches ledger
        $pdo = new PDO('sqlite:'.$dbPath);
        $balance = (int) $pdo->query("SELECT quantity_units FROM stock_balances WHERE batch_id = {$batchId} AND status = 'available'")->fetchColumn();
        $ledgerSum = (int) $pdo->query("SELECT SUM(qty_delta_units) FROM stock_ledger WHERE batch_id = {$batchId} AND status = 'available'")->fetchColumn();

        expect($balance)->toBe(0)
            ->and($ledgerSum)->toBe(0);
    } finally {
        @unlink($dbPath);
        @unlink($dbPath.'-wal');
        @unlink($dbPath.'-shm');
    }
});

it('allocates batches expiring 2026-08-01, 2026-09-01, and 2026-10-01 in FEFO order while skipping blocked and expired batches', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $loc = Location::query()->where('code', 'A-01-1')->firstOrFail();

    $bExpired = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'B-EXP', 'expiry_date' => '2026-05-01']);
    $bBlocked = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'B-BLK', 'expiry_date' => '2026-07-15', 'blocked_at' => now(), 'blocked_reason' => 'QC']);
    $bOct = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'B-OCT', 'expiry_date' => '2026-10-01']);
    $bAug = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'B-AUG', 'expiry_date' => '2026-08-01']);
    $bSep = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'B-SEP', 'expiry_date' => '2026-09-01']);

    $stock = app(StockServiceContract::class);
    $doc = new StockDocumentRef('grn', 1, 'SHA-GRN-1');
    foreach ([$bExpired, $bBlocked, $bOct, $bAug, $bSep] as $b) {
        $stock->receive($productId, $b->id, $loc->id, 24, StockStatus::AVAILABLE, $doc);
    }

    $lines = app(FefoAllocatorContract::class)->allocate($productId, 72, $shaId, [
        'as_of' => CarbonImmutable::parse('2026-06-01'),
    ]);

    expect(array_map(static fn ($l): string => $l->expiryDate, $lines))
        ->toBe(['2026-08-01', '2026-09-01', '2026-10-01']);
});

it('refuses releasing 2026-09-01 batch while 2026-08-01 is available unless supervisor overrides with reason and counts it', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $supRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $supervisor = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $supervisor->id,
        'role_id' => $supRoleId,
        'branch_id' => $shaId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $loc = Location::query()->where('code', 'A-01-1')->firstOrFail();

    $bAug = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'G-AUG', 'expiry_date' => '2026-08-01']);
    $bSep = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'G-SEP', 'expiry_date' => '2026-09-01']);

    $stock = app(StockServiceContract::class);
    $stock->receive($productId, $bAug->id, $loc->id, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1'));
    $stock->receive($productId, $bSep->id, $loc->id, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 2, 'GRN-2'));

    $guard = app(FefoGuardContract::class);
    $asOf = CarbonImmutable::parse('2026-06-01');

    expect(fn () => $guard->assertRelease($shaId, $bSep->id, 24, null, null, null, null, $asOf))
        ->toThrow(DomainException::class);

    $override = $guard->assertRelease($shaId, $bSep->id, 24, $supervisor, 'Customer shelf-life requirement', 'sales_order', 1, $asOf);
    expect($override)->toBeInstanceOf(FefoOverride::class)
        ->and(FefoOverride::withoutGlobalScopes()->where('branch_id', $shaId)->count())->toBe(1);
});

it('rejects stock_ledger UPDATE/DELETE and detects manually altered stock_balances via ledger:verify', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $loc = Location::query()->where('code', 'A-01-1')->firstOrFail();
    $batch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'IMM-1', 'expiry_date' => '2027-06-30']);

    $entry = app(StockServiceContract::class)->receive($productId, $batch->id, $loc->id, 48, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1'));

    expect(fn () => $entry->update(['qty_delta_units' => 99]))->toThrow(ImmutableDocumentException::class)
        ->and(fn () => $entry->delete())->toThrow(ImmutableDocumentException::class)
        ->and(fn () => DB::table('stock_ledger')->where('id', $entry->id)->update(['qty_delta_units' => 99]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('stock_ledger')->where('id', $entry->id)->delete())->toThrow(QueryException::class);

    // Alter balance manually -> ledger:verify fails and reports the mismatch
    StockBalance::withoutGlobalScopes()->where('batch_id', $batch->id)->update(['quantity_units' => 999]);
    expect(app(StockLedgerVerifier::class)->verify($shaId))->toHaveCount(1);
    $this->artisan('ledger:verify', ['--branch' => $shaId])->assertExitCode(1);
});

it('restores availability on reserve->release and removes stock from available when moved to quarantine', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $loc = Location::query()->where('code', 'A-01-1')->firstOrFail();
    $batch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'RES-1', 'expiry_date' => '2027-06-30']);

    $stock = app(StockServiceContract::class);
    $stock->receive($productId, $batch->id, $loc->id, 100, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1'));

    $reservation = $stock->reserve($productId, 40, $shaId, new StockDocumentRef('so', 1, 'SO-1'));
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(60)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::RESERVED))->toBe(40);

    $stock->release($reservation);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(100)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::RESERVED))->toBe(0);

    $stock->changeStatus($productId, $batch->id, $loc->id, StockStatus::AVAILABLE, StockStatus::QUARANTINE, 25, new StockDocumentRef('qc', 1, 'QC-1'));
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(75)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::QUARANTINE))->toBe(25)
        ->and(app(StockLedgerVerifier::class)->verify($shaId))->toBe([]);
});

it('supports location transfers, blocks inter-branch transfers by default, and requires a second user when enabled', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $whRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');

    $shaUser = User::factory()->create();
    $kofUser = User::factory()->create();
    DB::table('role_assignments')->insert([
        ['user_id' => $shaUser->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $kofUser->id, 'role_id' => $whRoleId, 'branch_id' => $kofId, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $shaLoc1 = Location::withoutGlobalScopes()->where('branch_id', $shaId)->where('code', 'A-01-1')->firstOrFail();
    $shaLoc2 = Location::withoutGlobalScopes()->where('branch_id', $shaId)->where('code', 'A-02-1')->firstOrFail();
    $kofLoc = Location::withoutGlobalScopes()->where('branch_id', $kofId)->where('code', 'A-01-1')->firstOrFail();
    $batch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'XFER-1', 'expiry_date' => '2027-06-30']);

    $stock = app(StockServiceContract::class);
    $transfers = app(StockTransferServiceContract::class);
    $stock->receive($productId, $batch->id, $shaLoc1->id, 96, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1', $shaUser->id));

    // Location-to-location
    $locTrf = $transfers->createDraft(StockTransfer::TYPE_LOCATION, $shaLoc1->id, $shaLoc2->id, [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 24]], $shaUser);
    $locTrf = $transfers->dispatch($locTrf, $shaUser);
    $locTrf = $transfers->receive($locTrf, $shaUser);
    expect($locTrf->status)->toBe(StockTransfer::STATUS_RECEIVED);

    // Inter-branch disabled by default
    expect(fn () => $transfers->createDraft(StockTransfer::TYPE_BRANCH, $shaLoc1->id, $kofLoc->id, [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 24]], $shaUser))
        ->toThrow(DomainException::class);

    // Enable setting -> requires different user at receiving branch
    app(SettingsContract::class)->set('interbranch_transfers_enabled', true, null, '2026-01-01', $shaUser->id);
    $brTrf = $transfers->createDraft(StockTransfer::TYPE_BRANCH, $shaLoc1->id, $kofLoc->id, [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 24]], $shaUser);
    $brTrf = $transfers->dispatch($brTrf, $shaUser);

    expect(fn () => $transfers->receive($brTrf, $shaUser))->toThrow(AuthorizationException::class);

    $brTrf = $transfers->receive($brTrf, $kofUser);
    expect($brTrf->status)->toBe(StockTransfer::STATUS_RECEIVED)
        ->and($stock->balanceUnits($kofId, $productId, StockStatus::AVAILABLE))->toBe(24)
        ->and(app(StockLedgerVerifier::class)->verify())->toBe([]);
});
