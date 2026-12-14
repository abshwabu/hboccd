<?php

use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockBalance;
use App\Modules\Warehouse\Models\StockLedgerEntry;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use App\Support\Exceptions\ImmutableDocumentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);
});

it('enforces append-only stock_ledger via both Eloquent guards and DB triggers', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $location = Location::query()->where('code', 'A-01-1')->firstOrFail();
    $batch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-STK-01',
        'expiry_date' => '2027-06-30',
    ]);

    $entry = StockLedgerEntry::query()->create([
        'branch_id' => $shaId,
        'product_id' => $productId,
        'batch_id' => $batch->id,
        'location_id' => $location->id,
        'status' => StockStatus::AVAILABLE,
        'qty_delta_units' => 240,
        'document_type' => 'opening_stock',
        'document_id' => 1,
        'document_no' => 'SHA-OPN-000001',
        'posted_at' => now(),
        'reason' => 'Opening stock',
    ]);

    // Eloquent guard blocks update & delete
    expect(fn () => $entry->update(['qty_delta_units' => 999]))
        ->toThrow(ImmutableDocumentException::class);
    expect(fn () => $entry->delete())
        ->toThrow(ImmutableDocumentException::class);

    // Raw DB trigger blocks UPDATE & DELETE at SQL engine level
    expect(fn () => DB::table('stock_ledger')->where('id', $entry->id)->update(['qty_delta_units' => 999]))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('stock_ledger')->where('id', $entry->id)->delete())
        ->toThrow(QueryException::class);
});

it('enforces unique key on stock_balances and verifies balances against stock_ledger via ledger:verify', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $location = Location::query()->where('code', 'A-01-1')->firstOrFail();
    $batch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-VER-01',
        'expiry_date' => '2027-06-30',
    ]);

    StockLedgerEntry::query()->create([
        'branch_id' => $shaId,
        'product_id' => $productId,
        'batch_id' => $batch->id,
        'location_id' => $location->id,
        'status' => StockStatus::AVAILABLE,
        'qty_delta_units' => 240,
        'document_type' => 'grn',
        'document_id' => 10,
        'document_no' => 'SHA-GRN-000010',
        'posted_at' => now(),
    ]);

    StockLedgerEntry::query()->create([
        'branch_id' => $shaId,
        'product_id' => $productId,
        'batch_id' => $batch->id,
        'location_id' => $location->id,
        'status' => StockStatus::AVAILABLE,
        'qty_delta_units' => -48,
        'document_type' => 'issue',
        'document_id' => 11,
        'document_no' => 'SHA-ISS-000011',
        'posted_at' => now(),
    ]);

    $balance = StockBalance::query()->create([
        'branch_id' => $shaId,
        'product_id' => $productId,
        'batch_id' => $batch->id,
        'location_id' => $location->id,
        'status' => StockStatus::AVAILABLE,
        'quantity_units' => 192,
    ]);

    // Unique constraint prevents duplicate balance row
    expect(fn () => StockBalance::query()->create([
        'branch_id' => $shaId,
        'product_id' => $productId,
        'batch_id' => $batch->id,
        'location_id' => $location->id,
        'status' => StockStatus::AVAILABLE,
        'quantity_units' => 10,
    ]))->toThrow(QueryException::class);

    // Matching balance -> 0 discrepancies and ledger:verify exits 0
    expect(app(StockLedgerVerifier::class)->verify($shaId))->toBe([]);
    $this->artisan('ledger:verify', ['--branch' => $shaId])
        ->expectsOutputToContain('0 discrepancies found')
        ->assertExitCode(0);

    // Corrupt balance directly -> ledger:verify detects exact diff and exits 1
    $balance->update(['quantity_units' => 200]);

    $diffs = app(StockLedgerVerifier::class)->verify($shaId);
    expect($diffs)->toHaveCount(1)
        ->and($diffs[0]['ledger_units'])->toBe(192)
        ->and($diffs[0]['balance_units'])->toBe(200)
        ->and($diffs[0]['diff_units'])->toBe(8);

    $this->artisan('ledger:verify', ['--branch' => $shaId])
        ->expectsOutputToContain('1 discrepancy(ies) found')
        ->assertExitCode(1);
});
