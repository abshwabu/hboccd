<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Filament\Resources\StockTransferResource;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockTransfer;
use App\Modules\Warehouse\Services\StockLedgerVerifier;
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

it('runs location transfer lifecycle (draft -> in_transit -> received) and supports cancelling in-transit transfers', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $whMgrRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $mgr = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $mgr->id,
        'role_id' => $whMgrRoleId,
        'branch_id' => $shaId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $locA = Location::query()->where('code', 'A-01-1')->firstOrFail();
    $locB = Location::query()->where('code', 'A-02-1')->firstOrFail();
    $batch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'LOT-TRF-1', 'expiry_date' => '2027-06-30']);

    $stock = app(StockServiceContract::class);
    $transfers = app(StockTransferServiceContract::class);

    $stock->receive($productId, $batch->id, $locA->id, 120, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'SHA-GRN-000001', $mgr->id));

    // Create & dispatch 48 units
    $transfer = $transfers->createDraft(
        StockTransfer::TYPE_LOCATION,
        $locA->id,
        $locB->id,
        [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 48]],
        $mgr,
    );

    expect($transfer->transfer_no)->toStartWith('SHA-TRF-')
        ->and($transfer->status)->toBe(StockTransfer::STATUS_DRAFT);

    $transfer = $transfers->dispatch($transfer, $mgr);
    expect($transfer->status)->toBe(StockTransfer::STATUS_IN_TRANSIT)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(72)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::IN_TRANSIT))->toBe(48);

    $transfer = $transfers->receive($transfer, $mgr);
    expect($transfer->status)->toBe(StockTransfer::STATUS_RECEIVED)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::IN_TRANSIT))->toBe(0)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(120);

    // Dispatch a second transfer and cancel it while in_transit -> returns stock to available
    $transfer2 = $transfers->createDraft(
        StockTransfer::TYPE_VAN_TOPUP,
        $locA->id,
        $locB->id,
        [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 24]],
        $mgr,
    );
    $transfer2 = $transfers->dispatch($transfer2, $mgr);
    expect($stock->balanceUnits($shaId, $productId, StockStatus::IN_TRANSIT))->toBe(24);

    $transfer2 = $transfers->cancel($transfer2, $mgr, 'Van broke down');
    expect($transfer2->status)->toBe(StockTransfer::STATUS_CANCELLED)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::IN_TRANSIT))->toBe(0)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(120)
        ->and(app(StockLedgerVerifier::class)->verify())->toBe([]);
});

it('blocks inter-branch transfers when interbranch_transfers_enabled is false, and requires a second user at the receiving branch when enabled', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $whMgrRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');

    $shaUser = User::factory()->create();
    $kofUser = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $shaUser->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $kofUser->id, 'role_id' => $whMgrRoleId, 'branch_id' => $kofId, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $productId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $shaLoc = Location::withoutGlobalScopes()->where('branch_id', $shaId)->where('code', 'A-01-1')->firstOrFail();
    $kofLoc = Location::withoutGlobalScopes()->where('branch_id', $kofId)->where('code', 'A-01-1')->firstOrFail();
    $batch = Batch::query()->create(['product_id' => $productId, 'batch_code' => 'LOT-IBT-1', 'expiry_date' => '2027-06-30']);

    $stock = app(StockServiceContract::class);
    $transfers = app(StockTransferServiceContract::class);

    $stock->receive($productId, $batch->id, $shaLoc->id, 96, StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'SHA-GRN-000001', $shaUser->id));

    // Default setting interbranch_transfers_enabled = false -> refused!
    expect(fn () => $transfers->createDraft(
        StockTransfer::TYPE_BRANCH,
        $shaLoc->id,
        $kofLoc->id,
        [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 48]],
        $shaUser,
    ))->toThrow(DomainException::class);

    // Enable interbranch_transfers_enabled setting
    app(SettingsContract::class)->set('interbranch_transfers_enabled', true, null, '2026-01-01', $shaUser->id);

    $transfer = $transfers->createDraft(
        StockTransfer::TYPE_BRANCH,
        $shaLoc->id,
        $kofLoc->id,
        [['product_id' => $productId, 'batch_id' => $batch->id, 'qty_units' => 48]],
        $shaUser,
    );
    $transfer = $transfers->dispatch($transfer, $shaUser);

    // Same user who created/dispatched cannot receive even if Owner
    expect(fn () => $transfers->receive($transfer, $shaUser))
        ->toThrow(AuthorizationException::class);

    // Second user at receiving branch (KOF) succeeds
    $transfer = $transfers->receive($transfer, $kofUser);

    expect($transfer->status)->toBe(StockTransfer::STATUS_RECEIVED)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::AVAILABLE))->toBe(48)
        ->and($stock->balanceUnits($shaId, $productId, StockStatus::IN_TRANSIT))->toBe(0)
        ->and($stock->balanceUnits($kofId, $productId, StockStatus::AVAILABLE))->toBe(48)
        ->and(app(StockLedgerVerifier::class)->verify())->toBe([]);

    // Filament resource discovered and renders
    expect(Filament::getPanel('admin')->getResources())->toContain(StockTransferResource::class);
    $this->actingAs($shaUser)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/stock-transfers')
        ->assertOk()
        ->assertSee($transfer->transfer_no);
});
