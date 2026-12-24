<?php

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use App\Modules\Purchasing\Filament\Resources\SupplierPaymentResource;
use App\Modules\Receiving\Filament\Resources\GateLogResource;
use App\Support\BranchOptions;
use Database\Seeders\FullPlatformDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('dropdowns strictly scope staff, zones, locations, bank accounts, and POs to the active branch', function (): void {
    $this->seed(FullPlatformDemoSeeder::class);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');

    $shaCashierId = (int) DB::table('users')->where('email', 'cashier.sha@hboccd.com')->value('id');
    $kofCashierId = (int) DB::table('users')->where('email', 'cashier.kof@hboccd.com')->value('id');

    $shaPoId = (int) DB::table('purchase_orders')->where('branch_id', $shaId)->value('id');
    $kofPoId = (int) DB::table('purchase_orders')->where('branch_id', $kofId)->value('id');

    $shaZoneIds = DB::table('zones')->where('branch_id', $shaId)->pluck('id')->map(static fn (mixed $v): int => (int) $v)->all();
    $kofZoneIds = DB::table('zones')->where('branch_id', $kofId)->pluck('id')->map(static fn (mixed $v): int => (int) $v)->all();

    $shaBankIds = DB::table('bank_accounts')->where('branch_id', $shaId)->pluck('id')->map(static fn (mixed $v): int => (int) $v)->all();
    $kofBankIds = DB::table('bank_accounts')->where('branch_id', $kofId)->pluck('id')->map(static fn (mixed $v): int => (int) $v)->all();

    // Switch to Shashemene (SHA)
    app(BranchContextContract::class)->setBranch($shaId);

    // 1. Staff dropdown contains Shashemene staff, NEVER Kofele-only staff
    $shaUsers = BranchOptions::users();
    expect($shaUsers)->toHaveKey($shaCashierId)
        ->and($shaUsers)->not->toHaveKey($kofCashierId);

    // 2. Zones dropdown contains ONLY Shashemene zones (never Kofele zones)
    $zoneOptions = PurchaseOrderResource::zoneOptions();
    expect(array_keys($zoneOptions))->toContain($shaZoneIds[0])
        ->and(array_keys($zoneOptions))->not->toContain($kofZoneIds[0]);

    // 3. Locations dropdown contains ONLY Shashemene locations by default
    $shaLocIds = array_keys(BranchOptions::locations());
    $kofLocId = (int) DB::table('locations')->where('branch_id', $kofId)->value('id');
    expect($shaLocIds)->not->toContain($kofLocId);

    // 4. Gate Log PO dropdown contains ONLY Shashemene POs
    $poOptions = GateLogResource::purchaseOrderOptions();
    expect($poOptions)->toHaveKey($shaPoId)
        ->and($poOptions)->not->toHaveKey($kofPoId);

    // 5. Supplier Payment bank account dropdown contains ONLY Shashemene bank accounts
    $bankOptions = SupplierPaymentResource::bankAccountOptions();
    expect(array_keys($bankOptions))->toContain($shaBankIds[0])
        ->and(array_keys($bankOptions))->not->toContain($kofBankIds[0]);

    // Switch to Kofele (KOF) and confirm mirror isolation
    app(BranchContextContract::class)->setBranch($kofId);
    $kofUsers = BranchOptions::users();
    expect($kofUsers)->toHaveKey($kofCashierId)
        ->and($kofUsers)->not->toHaveKey($shaCashierId);
});
