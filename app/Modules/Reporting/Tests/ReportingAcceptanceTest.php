<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\Exports\ReportArrayExport;
use App\Modules\Reporting\Jobs\GenerateHeavyReportJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class, CatalogDemoSeeder::class]);
});

test('1. deterministic multi-branch dataset ties across 10+ reports including stock value = Finance inventory account and consolidated = sum of branches', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create();
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $productId = (int) DB::table('products')->value('id');

    // Seed inventory_costs (SHA = 10,000.00, KOF = 5,000.00 -> Total 15,000.00)
    DB::table('inventory_costs')->insert([
        ['branch_id' => $sha->id, 'product_id' => $productId, 'qty_on_hand_units' => 1000, 'total_cost_etb' => '10000.00', 'weighted_avg_unit_cost' => '10.0000', 'created_at' => now(), 'updated_at' => now()],
        ['branch_id' => $kof->id, 'product_id' => $productId, 'qty_on_hand_units' => 500, 'total_cost_etb' => '5000.00', 'weighted_avg_unit_cost' => '10.0000', 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Seed matching Finance GL inventory account (1200) = 10,000.00 on SHA and 5,000.00 on KOF
    $invAcctId = DB::table('accounts')->insertGetId([
        'code' => '1200',
        'name' => 'Inventory - Full Goods',
        'type' => 'asset',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $eqAcctId = DB::table('accounts')->insertGetId([
        'code' => '3000',
        'name' => 'Opening Equity',
        'type' => 'equity',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([[$sha->id, '10000.00', 'JRN-SHA-1'], [$kof->id, '5000.00', 'JRN-KOF-1']] as [$bid, $amt, $jno]) {
        $jid = DB::table('journals')->insertGetId([
            'journal_no' => $jno,
            'branch_id' => $bid,
            'date' => '2026-06-01',
            'status' => 'posted',
            'total_debit' => $amt,
            'total_credit' => $amt,
            'memo' => 'Opening stock',
            'posted_by' => $owner->id,
            'posted_at' => '2026-06-01 09:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert([
            ['journal_id' => $jid, 'branch_id' => $bid, 'account_id' => $invAcctId, 'debit' => $amt, 'credit' => '0.00', 'created_at' => now()],
            ['journal_id' => $jid, 'branch_id' => $bid, 'account_id' => $eqAcctId, 'debit' => '0.00', 'credit' => $amt, 'created_at' => now()],
        ]);
    }

    // Seed posted sales invoices: SHA depot 2,000.00 (VAT 260.87), KOF van 3,000.00 (VAT 391.30)
    $shaInvId = DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-SHA-001',
        'branch_id' => $sha->id,
        'channel' => 'depot',
        'status' => 'posted',
        'goods_pre_vat' => '1739.13',
        'vat_total' => '260.87',
        'goods_incl_vat' => '2000.00',
        'net_due' => '2000.00',
        'due_date' => '2026-06-15',
        'posted_at' => '2026-06-05 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sales_invoice_lines')->insert([
        'sales_invoice_id' => $shaInvId,
        'line_type' => 'goods',
        'product_id' => $productId,
        'qty' => 100,
        'unit_price' => '20.0000',
        'amount' => '2000.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $kofInvId = DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-KOF-001',
        'branch_id' => $kof->id,
        'channel' => 'van',
        'status' => 'posted',
        'goods_pre_vat' => '2608.70',
        'vat_total' => '391.30',
        'goods_incl_vat' => '3000.00',
        'net_due' => '3000.00',
        'due_date' => '2026-06-20',
        'posted_at' => '2026-06-10 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('sales_invoice_lines')->insert([
        'sales_invoice_id' => $kofInvId,
        'line_type' => 'goods',
        'product_id' => $productId,
        'qty' => 150,
        'unit_price' => '20.0000',
        'amount' => '3000.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Seed empties ledger (customer = 40 cases / 8,000.00 ETB, bottler = 100 cases / 20,000.00 ETB)
    $retId = DB::table('returnable_items')->value('id');
    if ($retId === null) {
        $retId = DB::table('returnable_items')->insertGetId([
            'code' => 'CRATE-24',
            'name' => 'RGB Crate 24',
            'kind' => 'crate',
            'deposit_amount' => '200.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    DB::table('empties_ledger')->insert([
        ['branch_id' => $sha->id, 'returnable_item_id' => $retId, 'party_type' => 'customer', 'party_id' => 1, 'condition' => 'good', 'qty_delta' => 40, 'value_delta' => '8000.00', 'document_type' => 'SalesInvoice', 'document_id' => $shaInvId, 'posted_at' => now(), 'created_at' => now()],
        ['branch_id' => $sha->id, 'returnable_item_id' => $retId, 'party_type' => 'bottler', 'party_id' => 1, 'condition' => 'good', 'qty_delta' => 100, 'value_delta' => '20000.00', 'document_type' => 'GoodsReceipt', 'document_id' => 1, 'posted_at' => now(), 'created_at' => now()],
    ]);

    // Seed KPI count accuracy
    app(OwnerDashboardContract::class)->recordKpiSnapshot($sha->id, '2026-06', 'count_accuracy', '99.5000', '99.0000', true);

    /** @var ReportRunnerContract $runner */
    $runner = app(ReportRunnerContract::class);
    $shaF = new ReportFilters('2026-06-01', '2026-06-30', $sha->id, false);
    $kofF = new ReportFilters('2026-06-01', '2026-06-30', $kof->id, false);
    $conF = new ReportFilters('2026-06-01', '2026-06-30', null, true);

    // 1. Sales by channel (SHA = 2000, KOF = 3000, Consolidated = 5000)
    $shaSales = $runner->run('sales.by_channel', $shaF, $owner);
    $kofSales = $runner->run('sales.by_channel', $kofF, $owner);
    $conSales = $runner->run('sales.by_channel', $conF, $owner);
    expect($shaSales->rows)->toHaveCount(1);
    expect($shaSales->rows[0]['total_etb'])->toBe('2000.00');
    expect($kofSales->rows[0]['total_etb'])->toBe('3000.00');
    expect($conSales->rows)->toHaveCount(2);

    // 2. Sales by SKU (SHA revenue 2000, COGS 1000, Margin 1000)
    $sku = $runner->run('sales.by_sku', $shaF, $owner);
    expect($sku->rows[0]['revenue'])->toBe('2000.00');
    expect($sku->rows[0]['cost'])->toBe('1000.00');
    expect($sku->rows[0]['margin'])->toBe('1000.00');

    // 3. Sales by customer
    expect($runner->run('sales.by_customer', $conF, $owner)->rows)->not->toBeEmpty();

    // 4. Credit aging (consolidated = 2 invoices)
    expect($runner->run('credit.aging', $conF, $owner)->rows)->toHaveCount(2);

    // 5 & 6. Empties customer & bottler balances
    $empCust = $runner->run('empties.customer_balances', $shaF, $owner);
    expect($empCust->rows[0]['cases'])->toBe(40);
    expect($empCust->rows[0]['value_etb'])->toBe('8000.00');
    $empBot = $runner->run('empties.bottler_balance', $shaF, $owner);
    expect($empBot->rows[0]['cases'])->toBe(100);

    // 7. Finance VAT (consolidated output VAT = 260.87 + 391.30 = 652.17)
    $vat = $runner->run('finance.vat', $conF, $owner);
    expect($vat->rows[0]['vat_etb'])->toBe('652.17');

    // 8 & 9. Finance Trial Balance ties to Stock Valuation (1200 Inventory = 15,000.00)
    $tb = collect($runner->run('finance.trial_balance', $conF, $owner)->rows)->keyBy('code');
    $val = collect($runner->run('finance.stock_and_empties_valuation', $conF, $owner)->rows)->keyBy('category');
    expect($tb['1200']['debit'])->toBe('15000.00');
    expect($val['Full Goods Inventory']['value_etb'])->toBe($tb['1200']['debit']);

    // 10. KPI Count Accuracy
    $kpi = $runner->run('ops.count_accuracy', $shaF, $owner);
    expect($kpi->rows[0]['value'])->toBe('99.50');
});

test('2. permissions strip cost columns for users without view_cost and exports match on-screen rows', function (): void {
    Storage::fake('local');
    Queue::fake();

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create();
    $qso = User::factory()->create();
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $qsoRoleId = (int) DB::table('roles')->where('name', 'Quality and Safety Officer')->value('id');
    DB::table('role_assignments')->insert([
        ['user_id' => $owner->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $qso->id, 'role_id' => $qsoRoleId, 'branch_id' => $sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    /** @var ReportRunnerContract $runner */
    $runner = app(ReportRunnerContract::class);
    $filters = new ReportFilters('2026-06-01', '2026-06-30', $sha->id, false);

    // Without view_cost: no cost or margin columns
    $qsoSku = $runner->run('sales.by_sku', $filters, $qso);
    expect(array_map(static fn ($c) => $c->key, $qsoSku->columns))->not->toContain('cost')->not->toContain('margin');

    // Excel export array matches on-screen rows
    $vatResult = $runner->run('finance.vat', $filters, $owner);
    $export = new ReportArrayExport($vatResult);
    expect(count($export->array()))->toBe(count($vatResult->rows) + 1); // +1 for TOTAL row

    $xlsx = $runner->requestExport('finance.vat', $filters, 'xlsx', $owner, 'local');
    expect($xlsx['queued'])->toBeFalse();
    Storage::disk('local')->assertExists((string) $xlsx['path']);

    // Heavy report (> 93 days) queues job
    $heavy = $runner->requestExport('finance.vat', new ReportFilters('2026-01-01', '2026-12-31', $sha->id, false), 'pdf', $owner, 'local');
    expect($heavy['queued'])->toBeTrue();
    Queue::assertPushed(GenerateHeavyReportJob::class);
});

test('3. performance: monthly sales report on 50,000 invoice lines completes under 10 seconds', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create();
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $productId = (int) DB::table('products')->value('id');
    $invId = DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'INV-PERF-50K',
        'branch_id' => $sha->id,
        'channel' => 'depot',
        'status' => 'posted',
        'net_due' => '500000.00',
        'posted_at' => '2026-06-15 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Insert 50,000 invoice lines in 50 batches of 1,000
    $now = now()->toDateTimeString();
    $chunk = [];
    for ($i = 0; $i < 1000; $i++) {
        $chunk[] = [
            'sales_invoice_id' => $invId,
            'line_type' => 'goods',
            'product_id' => $productId,
            'qty' => 1,
            'unit_price' => '10.0000',
            'amount' => '10.00',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    for ($b = 0; $b < 50; $b++) {
        DB::table('sales_invoice_lines')->insert($chunk);
    }

    /** @var ReportRunnerContract $runner */
    $runner = app(ReportRunnerContract::class);
    $start = microtime(true);
    $result = $runner->run('sales.by_sku', new ReportFilters('2026-06-01', '2026-06-30', $sha->id, false), $owner);
    $elapsed = microtime(true) - $start;

    expect($elapsed)->toBeLessThan(10.0);
    expect($result->rows)->toHaveCount(1);
    expect($result->rows[0]['qty'])->toBe(50000);
    expect($result->rows[0]['revenue'])->toBe('500000.00');
});
