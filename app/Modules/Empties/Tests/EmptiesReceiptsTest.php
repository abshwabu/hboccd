<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Filament\Resources\EmptiesReceiptResource;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Models\EmptiesReceipt;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);
});

it('enforces recount/sort before posting, rejects broken/foreign, applies damaged_empties_credit_mode, tracks balance before/after, and requires dual sign-offs for to_bottler', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $clerkRoleId = (int) DB::table('roles')->where('name', 'Empties Clerk')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $clerk = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $clerk->id, 'role_id' => $clerkRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');
    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $customerId = (int) DB::table('customers')->insertGetId([
        'branch_id' => $shaId,
        'code' => 'CUST-REC-1',
        'name' => 'Awash Hotel',
        'type' => 'credit',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $ledger = app(EmptiesLedgerServiceContract::class);
    $receipts = app(EmptiesReceiptServiceContract::class);

    // Seed customer owing 20 cases before return
    $ledger->recordEmptyCaseSkuMovement($shaId, EmptiesLedgerEntry::PARTY_CUSTOMER, $customerId, $emptyCaseId, 20, EmptiesLedgerEntry::CONDITION_GOOD, 'sales_invoice', 1, 'INV-1', null, $gm);

    // Set damaged_empties_credit_mode = 'partial' (50% credit on damaged)
    app(SettingsContract::class)->set('damaged_empties_credit_mode', 'partial', $shaId, '2026-01-01', $gm->id);

    // 1. Customer returns 12 cases counted at source, but warehouse recounts 10 (diff = -2): 6 good, 2 damaged, 1 foreign, 1 broken
    $receipt = $receipts->createDraft([
        'branch_id' => $shaId,
        'party_type' => EmptiesLedgerEntry::PARTY_CUSTOMER,
        'party_id' => $customerId,
        'reference_type' => EmptiesReceipt::REF_CUSTOMER_DEPOT,
    ], [[
        'empty_case_product_id' => $emptyCaseId,
        'qty_counted_at_source' => 12,
    ]], $clerk);

    expect($receipt->receipt_no)->toStartWith('SHA-EMP-')
        ->and($receipt->balance_before['cases'][0]['complete_cases'])->toBe(20);

    // Cannot post before sort is complete
    expect(fn () => $receipts->post($receipt, $clerk))
        ->toThrow(DomainException::class, 'sort');

    $line = $receipt->lines->firstOrFail();
    $unitDep = (float) $line->deposit_per_unit;

    $receipt = $receipts->recordWarehouseRecountAndSort($receipt, [[
        'line_id' => $line->id,
        'qty_recounted_at_warehouse' => 10,
        'qty_good' => 6,
        'qty_damaged' => 2,
        'qty_foreign' => 1,
        'qty_broken' => 1,
    ]], $clerk, '0.50');

    // Difference = 10 - 12 = -2; Credit = 6*unitDep + 2*0.50*unitDep = 7 * unitDep (foreign & broken = 0)
    $expectedCredit = number_format(7 * $unitDep, 2, '.', '');
    expect($line->refresh()->count_difference)->toBe(-2)
        ->and($receipt->total_credit_etb)->toBe($expectedCredit);

    // Post -> depot stock gets 6 good + 2 damaged = 8 cases; customer balance drops from 20 -> 12 cases!
    $receipt = $receipts->post($receipt, $clerk);
    expect($receipt->status)->toBe(EmptiesReceipt::STATUS_POSTED)
        ->and($receipt->balance_after['cases'][0]['complete_cases'])->toBe(12);

    // 2. Empties going to bottler (to_bottler) require joint signatures in document_signoffs!
    $ledger->recordEmptyCaseSkuMovement($shaId, EmptiesLedgerEntry::PARTY_BOTTLER, $supplierId, $emptyCaseId, 10, EmptiesLedgerEntry::CONDITION_GOOD, 'grn', 2, 'GRN-2', null, $gm);

    $toBottler = $receipts->createDraft([
        'branch_id' => $shaId,
        'party_type' => EmptiesLedgerEntry::PARTY_BOTTLER,
        'party_id' => $supplierId,
        'reference_type' => EmptiesReceipt::REF_TO_BOTTLER,
        'vehicle_plate' => 'AA-3-99001',
    ], [[
        'empty_case_product_id' => $emptyCaseId,
        'qty_counted_at_source' => 5,
    ]], $clerk);

    $tbLine = $toBottler->lines->firstOrFail();
    $toBottler = $receipts->recordWarehouseRecountAndSort($toBottler, [[
        'line_id' => $tbLine->id,
        'qty_recounted_at_warehouse' => 5,
        'qty_good' => 5,
    ]], $clerk);

    // Blocked without joint signatures
    expect(fn () => $receipts->post($toBottler, $clerk))
        ->toThrow(DomainException::class, 'joint count and signatures');

    // Record both driver + storekeeper sign-offs -> posts cleanly!
    $signoffs = app(SignoffServiceContract::class);
    $signoffs->recordDriverSignoff($toBottler, $shaId, 'Bottler Driver', true, $clerk);
    $signoffs->recordUserSignoff($toBottler, $shaId, 'storekeeper', $clerk, 'confirmation_pin', '1234');

    $toBottler = $receipts->post($toBottler->refresh(), $clerk);
    expect($toBottler->status)->toBe(EmptiesReceipt::STATUS_POSTED)
        ->and($toBottler->balance_after['cases'][0]['complete_cases'])->toBe(5);

    // Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(EmptiesReceiptResource::class);
    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/empties-receipts')
        ->assertOk()
        ->assertSee($receipt->receipt_no);
});
