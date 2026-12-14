<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Filament\Pages\EmptiesBalancesPage;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Support\Exceptions\ImmutableDocumentException;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);
});

it('expands empty-case SKUs into separate bottle/crate rows, ignores PET products, enforces append-only triggers, and computes party balances in components, cases, and ETB', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $gm = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $gm->id,
        'role_id' => $gmRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');
    $bottleItemId = (int) DB::table('returnable_items')->where('type', 'bottle')->value('id');
    $crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');
    $palletItemId = (int) DB::table('returnable_items')->where('type', 'pallet')->value('id');

    // Seeded PET product (is_returnable = false, no returnable_links)
    $petId = (int) DB::table('products')->where('code', 'COKE-500-PET-12')->value('id');

    $customerId = (int) DB::table('customers')->insertGetId([
        'branch_id' => $shaId,
        'code' => 'CUST-EMP-1',
        'name' => 'Bole Cafe',
        'type' => 'credit',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');

    $service = app(EmptiesLedgerServiceContract::class);

    // 1. PET product NEVER creates returnable rows
    $petRows = $service->recordEmptyCaseSkuMovement(
        $shaId, EmptiesLedgerEntry::PARTY_WAREHOUSE, null, $petId, 10, EmptiesLedgerEntry::CONDITION_GOOD, 'test', 1, 'PET-1', null, $gm
    );
    expect($petRows)->toBe([])
        ->and(EmptiesLedgerEntry::withoutGlobalScopes()->count())->toBe(0);

    // 2. Receiving 5 empty cases of EMP-300-CR-24RB into depot writes 120 bottles + 5 crates (separate accounts!)
    $depotRows = $service->recordEmptyCaseSkuMovement(
        $shaId, EmptiesLedgerEntry::PARTY_WAREHOUSE, null, $emptyCaseId, 5, EmptiesLedgerEntry::CONDITION_GOOD, 'empties_receipt', 10, 'EMP-001', null, $gm
    );
    expect($depotRows)->toHaveCount(2);

    // Also add 3 loose bottles and 2 pallets directly
    $service->recordComponentMovement($shaId, EmptiesLedgerEntry::PARTY_WAREHOUSE, null, $bottleItemId, 3, EmptiesLedgerEntry::CONDITION_GOOD, 'empties_receipt', 10, 'EMP-001', null, $gm);
    if ($palletItemId > 0) {
        $service->recordComponentMovement($shaId, EmptiesLedgerEntry::PARTY_WAREHOUSE, null, $palletItemId, 2, EmptiesLedgerEntry::CONDITION_GOOD, 'empties_receipt', 10, 'EMP-001', null, $gm);
    }

    $depotSummary = collect($service->depotStockSummary($shaId));
    expect($depotSummary->firstWhere('returnable_item_id', $bottleItemId)['qty'])->toBe(123)
        ->and($depotSummary->firstWhere('returnable_item_id', $crateItemId)['qty'])->toBe(5);

    // 3. Customer balance: 2 full cases (48 bottles + 2 crates) + 4 loose bottles -> 2 complete cases + 4 loose bottles + exact ETB value
    $service->recordEmptyCaseSkuMovement($shaId, EmptiesLedgerEntry::PARTY_CUSTOMER, $customerId, $emptyCaseId, 2, EmptiesLedgerEntry::CONDITION_GOOD, 'sales_invoice', 20, 'INV-20', null, $gm);
    $service->recordComponentMovement($shaId, EmptiesLedgerEntry::PARTY_CUSTOMER, $customerId, $bottleItemId, 4, EmptiesLedgerEntry::CONDITION_GOOD, 'sales_invoice', 20, 'INV-20', null, $gm);

    $custBalance = $service->partyBalance($shaId, EmptiesLedgerEntry::PARTY_CUSTOMER, $customerId);
    expect($custBalance->cases)->toHaveCount(1)
        ->and($custBalance->cases[0]['empty_case_code'])->toBe('EMP-300-CR-24RB')
        ->and($custBalance->cases[0]['complete_cases'])->toBe(2)
        ->and(array_values($custBalance->cases[0]['loose_components']))->toBe([4])
        ->and((float) $custBalance->totalValueEtb)->toBeGreaterThan(0);

    // Bottler balance: 10 cases owed
    $service->recordEmptyCaseSkuMovement($shaId, EmptiesLedgerEntry::PARTY_BOTTLER, $supplierId, $emptyCaseId, 10, EmptiesLedgerEntry::CONDITION_GOOD, 'grn', 30, 'GRN-30', null, $gm);
    $bottlerBalance = $service->partyBalance($shaId, EmptiesLedgerEntry::PARTY_BOTTLER, $supplierId);
    expect($bottlerBalance->cases[0]['complete_cases'])->toBe(10);

    // 4. Append-only enforcement at both Eloquent and DB trigger levels
    $firstRow = EmptiesLedgerEntry::withoutGlobalScopes()->firstOrFail();
    expect(fn () => $firstRow->update(['qty_delta' => 999]))->toThrow(ImmutableDocumentException::class)
        ->and(fn () => $firstRow->delete())->toThrow(ImmutableDocumentException::class)
        ->and(fn () => DB::table('empties_ledger')->where('id', $firstRow->id)->update(['qty_delta' => 999]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('empties_ledger')->where('id', $firstRow->id)->delete())->toThrow(QueryException::class);

    // 5. Filament EmptiesBalancesPage discovered & renders
    expect(Filament::getPanel('admin')->getPages())->toContain(EmptiesBalancesPage::class);
    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/empties-balances')
        ->assertOk()
        ->assertSee('Bole Cafe');
});
