<?php

use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Migration\Contracts\DataQualityGateContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, CatalogDemoSeeder::class]);
});

test('master-data quality gates catch blank weight, missing empty-case SKU link, duplicate customers, and negative limits', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    // Update a seeded product to have blank weight & mark returnable with no product_returnables link
    $prodId = (int) DB::table('products')->value('id');
    DB::table('products')->where('id', $prodId)->update(['weight_kg' => null, 'is_returnable' => true]);
    DB::table('returnable_links')->where('product_id', $prodId)->delete();

    // Duplicate customers sharing phone & ID, plus one negative credit limit
    DB::table('customers')->insert([
        ['branch_id' => $sha->id, 'code' => 'C-DUP-1', 'name' => 'Shop A', 'type' => 'account', 'id_number' => 'ID-999', 'phone' => '+251911223344', 'credit_limit' => '5000.00', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['branch_id' => $sha->id, 'code' => 'C-DUP-2', 'name' => 'Shop B', 'type' => 'account', 'id_number' => 'ID-999', 'phone' => '+251911223344', 'credit_limit' => '-100.00', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
    ]);

    /** @var DataQualityGateContract $gates */
    $gates = app(DataQualityGateContract::class);
    $res = $gates->runMasterDataChecks($sha->id);

    expect($res['passed'])->toBeFalse();
    $codes = array_column($res['issues'], 'code');
    expect($codes)->toContain('blank_status_or_weight')
        ->toContain('missing_empty_case_sku')
        ->toContain('duplicate_customer_id')
        ->toContain('duplicate_customer_phone')
        ->toContain('invalid_customer_limit');
});

test('opening-balance cross-checks fail when subledgers disagree with GL and pass when all 5 reconcile to the cent', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $invAcct = DB::table('accounts')->insertGetId(['code' => '1200', 'name' => 'Inventory', 'type' => 'asset', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $arAcct = DB::table('accounts')->insertGetId(['code' => '1100', 'name' => 'Receivables', 'type' => 'asset', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $apAcct = DB::table('accounts')->insertGetId(['code' => '2010', 'name' => 'Payables', 'type' => 'liability', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $eqAcct = DB::table('accounts')->insertGetId(['code' => '3900', 'name' => 'Opening Equity', 'type' => 'equity', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    $prodId = (int) DB::table('products')->value('id');

    // Subledgers: Stock = 10,000, AR = 4,000, AP = 3,000
    DB::table('inventory_costs')->insert([
        'branch_id' => $sha->id,
        'product_id' => $prodId,
        'qty_on_hand_units' => 1000,
        'total_cost_etb' => '10000.00',
        'weighted_avg_unit_cost' => '10.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sales_invoices')->insert([
        'invoice_no' => 'INV-DQ-1',
        'branch_id' => $sha->id,
        'channel' => 'depot',
        'status' => 'posted',
        'net_due' => '4000.00',
        'posted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $supId = DB::table('suppliers')->insertGetId(['code' => 'EABSC-DQ', 'name' => 'EABSC', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('supplier_ledger')->insert([
        'branch_id' => $sha->id,
        'supplier_id' => $supId,
        'entry_type' => 'opening',
        'entry_date' => '2026-07-01',
        'debit' => '0.00',
        'credit' => '3000.00',
        'reference_type' => 'OpeningBalance',
        'reference_id' => 1,
        'reference_no' => 'OPB-1',
        'created_at' => now(),
    ]);

    /** @var DataQualityGateContract $gates */
    $gates = app(DataQualityGateContract::class);

    // Before GL posting -> fails
    $before = $gates->runOpeningBalanceCrossChecks($sha->id);
    expect($before['passed'])->toBeFalse();
    expect($before['checks']['stock_vs_gl_inventory']['passed'])->toBeFalse();

    // Post matching balanced opening journal: Dr 1200 (10,000), Dr 1100 (4,000), Cr 2010 (3,000), Cr 3900 (11,000)
    $jid = DB::table('journals')->insertGetId([
        'journal_no' => 'JE-DQ-001',
        'branch_id' => $sha->id,
        'date' => '2026-07-01',
        'status' => 'posted',
        'total_debit' => '14000.00',
        'total_credit' => '14000.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('journal_lines')->insert([
        ['journal_id' => $jid, 'branch_id' => $sha->id, 'account_id' => $invAcct, 'debit' => '10000.00', 'credit' => '0.00', 'created_at' => now()],
        ['journal_id' => $jid, 'branch_id' => $sha->id, 'account_id' => $arAcct, 'debit' => '4000.00', 'credit' => '0.00', 'created_at' => now()],
        ['journal_id' => $jid, 'branch_id' => $sha->id, 'account_id' => $apAcct, 'debit' => '0.00', 'credit' => '3000.00', 'created_at' => now()],
        ['journal_id' => $jid, 'branch_id' => $sha->id, 'account_id' => $eqAcct, 'debit' => '0.00', 'credit' => '11000.00', 'created_at' => now()],
    ]);

    $after = $gates->runOpeningBalanceCrossChecks($sha->id);
    expect($after['passed'])->toBeTrue();
    expect($after['checks']['stock_vs_gl_inventory']['variance'])->toBe('0.00');
    expect($after['checks']['customer_debts_vs_gl_receivables']['variance'])->toBe('0.00');
    expect($after['checks']['supplier_balances_vs_gl_payables']['variance'])->toBe('0.00');
    expect($after['checks']['trial_balance_balanced']['variance'])->toBe('0.00');
});
