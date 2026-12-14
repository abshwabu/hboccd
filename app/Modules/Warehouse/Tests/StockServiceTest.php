<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Events\StockMoved;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);
});

it('receives, issues, changes status, transfers, reverses stock atomically and dispatches StockMoved after commit', function (): void {
    Event::fake([StockMoved::class]);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $user = User::factory()->create();
    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $locA = Location::query()->where('code', 'A-01-1')->firstOrFail();
    $locB = Location::query()->where('code', 'A-02-1')->firstOrFail();

    $batch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-2027-01',
        'expiry_date' => '2027-06-30',
    ]);

    $stock = app(StockServiceContract::class);
    $doc = new StockDocumentRef('grn', 1, 'SHA-GRN-000001', $user->id, 'Initial receipt');

    // 1. Receive 10 cases (240 units)
    $rcv = $stock->receive($productId, $batch->id, $locA->id, Qty::cases(10, 24), StockStatus::AVAILABLE, $doc);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(240);

    // 2. Issue 2 cases (48 units) -> 192 left
    $issueDoc = new StockDocumentRef('sales_invoice', 2, 'SHA-INV-000002', $user->id, 'Sale');
    $stock->issue($productId, $batch->id, $locA->id, 48, $issueDoc);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(192);

    // Refuses negative balance
    expect(fn () => $stock->issue($productId, $batch->id, $locA->id, 500, $issueDoc))
        ->toThrow(DomainException::class);

    // 3. Change status: 24 units available -> quarantine
    $quarantineDoc = new StockDocumentRef('qc_hold', 3, 'SHA-QC-000003', $user->id, 'Damaged crate');
    $stock->changeStatus($productId, $batch->id, $locA->id, StockStatus::AVAILABLE, StockStatus::QUARANTINE, 24, $quarantineDoc);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(168)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::QUARANTINE))->toBe(24);

    // 4. Transfer 48 units from locA to locB
    $xferDoc = new StockDocumentRef('transfer', 4, 'SHA-TRF-000004', $user->id, 'Re-slot');
    $xfer = $stock->transfer($productId, $batch->id, $locA->id, $locB->id, 48, $xferDoc);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(168);

    // 5. Reverse the transfer
    $reversals = $stock->reverse([$xfer['out']->id, $xfer['in']->id], 'Wrong bin', $user);
    expect($reversals)->toHaveCount(2);

    // Double-reversal is blocked
    expect(fn () => $stock->reverse([$xfer['out']->id], 'Duplicate', $user))
        ->toThrow(DomainException::class);

    // Ledger matches balances with 0 discrepancies
    expect(app(StockLedgerVerifier::class)->verify($shaId))->toBe([]);

    // StockMoved dispatched for all 5 committed operations
    Event::assertDispatched(StockMoved::class, 5);
});

it('reserves using FEFO order, skips expired and blocked batches, and releases cleanly', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $user = User::factory()->create();
    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $locA = Location::query()->where('code', 'A-01-1')->firstOrFail();

    $expiredBatch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-EXPIRED',
        'expiry_date' => '2026-01-01',
    ]);
    $blockedBatch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-BLOCKED',
        'expiry_date' => '2026-07-01',
        'blocked_at' => now(),
        'blocked_reason' => 'QC hold',
    ]);
    $soonerBatch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-SOONER',
        'expiry_date' => '2026-08-01',
    ]);
    $laterBatch = Batch::query()->create([
        'product_id' => $productId,
        'batch_code' => 'LOT-LATER',
        'expiry_date' => '2026-12-01',
    ]);

    $stock = app(StockServiceContract::class);
    $rcvDoc = new StockDocumentRef('grn', 10, 'SHA-GRN-000010', $user->id);

    $stock->receive($productId, $expiredBatch->id, $locA->id, 100, StockStatus::AVAILABLE, $rcvDoc);
    $stock->receive($productId, $blockedBatch->id, $locA->id, 100, StockStatus::AVAILABLE, $rcvDoc);
    $stock->receive($productId, $soonerBatch->id, $locA->id, 48, StockStatus::AVAILABLE, $rcvDoc);
    $stock->receive($productId, $laterBatch->id, $locA->id, 96, StockStatus::AVAILABLE, $rcvDoc);

    $asOf = CarbonImmutable::parse('2026-06-01');
    $orderDoc = new StockDocumentRef('sales_order', 20, 'SHA-SO-000020', $user->id);

    // Reserve 72 units -> must take all 48 from LOT-SOONER and 24 from LOT-LATER (skipping expired & blocked)
    $reservation = $stock->reserve($productId, 72, $shaId, $orderDoc, $asOf);

    expect($reservation->totalUnits())->toBe(72)
        ->and($reservation->lines)->toHaveCount(2)
        ->and($reservation->lines[0]->batchId)->toBe($soonerBatch->id)
        ->and($reservation->lines[0]->qtyUnits)->toBe(48)
        ->and($reservation->lines[1]->batchId)->toBe($laterBatch->id)
        ->and($reservation->lines[1]->qtyUnits)->toBe(24)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::RESERVED))->toBe(72);

    // Attempting to reserve more than remaining sellable (72 left) throws and rolls back cleanly
    expect(fn () => $stock->reserve($productId, 80, $shaId, $orderDoc, $asOf))
        ->toThrow(DomainException::class);

    // Issuing expired batch directly is also refused
    expect(fn () => $stock->issue($productId, $expiredBatch->id, $locA->id, 10, new StockDocumentRef('sales_invoice', 21, 'SHA-INV-21', $user->id, null, $asOf)))
        ->toThrow(DomainException::class);

    // Release returns all 72 units back to available
    $stock->release($reservation, 'Order cancelled', $user);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::RESERVED))->toBe(0)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(344)
        ->and(app(StockLedgerVerifier::class)->verify($shaId))->toBe([]);
});
