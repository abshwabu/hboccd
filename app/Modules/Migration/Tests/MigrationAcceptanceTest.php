<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Migration\Contracts\CutoverServiceContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\Models\ImportRun;
use App\Modules\Migration\Models\OpeningBalance;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        WarehouseLayoutSeeder::class,
    ]);
});

function writeMigrationAcceptanceCsv(array $headers, array $rows): string
{
    $path = sys_get_temp_dir().'/m18_acc_'.uniqid().'.csv';
    $fh = fopen($path, 'w');
    if ($fh !== false) {
        fputcsv($fh, $headers);
        foreach ($rows as $row) {
            fputcsv($fh, $row);
        }
        fclose($fh);
    }

    return $path;
}

test('1. stock import with missing expiry fails with row error; clean file loads and ledger totals equal file totals', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);
    $user = User::factory()->create();

    $product = DB::table('products')->first(['code', 'units_per_case']);
    $locationCode = (string) DB::table('locations')->where('branch_id', $sha->id)->value('code');

    /** @var ImportRunnerContract $runner */
    $runner = app(ImportRunnerContract::class);

    // Missing expiry date -> fails validation with clear row error
    $badCsv = writeMigrationAcceptanceCsv(
        ['product_code', 'batch_code', 'production_date', 'expiry_date', 'location_code', 'status', 'qty_cases', 'qty_loose', 'reason'],
        [[$product->code, 'B-NO-EXP', '2026-06-01', '', $locationCode, 'available', '10', '0', 'Opening']],
    );
    $badRun = $runner->dryRun('warehouse.opening_stock', $badCsv, $user, $sha->id);
    expect($badRun->error_rows)->toBe(1);
    expect($badRun->errors()->first()?->column)->toBe('expiry_date');

    // Clean file -> loads and stock_ledger total equals file total (25 cases * units_per_case)
    $goodCsv = writeMigrationAcceptanceCsv(
        ['product_code', 'batch_code', 'production_date', 'expiry_date', 'location_code', 'status', 'qty_cases', 'qty_loose', 'reason'],
        [[$product->code, 'B-OPEN-01', '2026-06-01', '2027-06-01', $locationCode, 'available', '25', '0', 'Opening']],
    );
    $goodRun = $runner->commit('warehouse.opening_stock', $goodCsv, $user, $sha->id);
    expect($goodRun->status)->toBe(ImportRun::STATUS_COMPLETED);

    $expectedUnits = 25 * (int) $product->units_per_case;
    $ledgerTotal = (int) DB::table('stock_ledger')->where('branch_id', $sha->id)->sum('qty_delta_units');
    expect($ledgerTotal)->toBe($expectedUnits);
});

test('2. opening trial balance imports only when debits equal credits', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);
    $user = User::factory()->create();

    DB::table('accounts')->insert([
        ['code' => '1010', 'name' => 'Cash', 'type' => 'asset', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ['code' => '3900', 'name' => 'Opening Equity', 'type' => 'equity', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);

    /** @var ImportRunnerContract $runner */
    $runner = app(ImportRunnerContract::class);

    // Out of balance by 0.01 -> rejected
    $unbalanced = writeMigrationAcceptanceCsv(
        ['cutover_date', 'account_code', 'debit', 'credit', 'memo'],
        [
            ['2026-07-01', '1010', '1000.01', '0.00', 'Cash'],
            ['2026-07-01', '3900', '0.00', '1000.00', 'Equity'],
        ],
    );
    $badRun = $runner->dryRun('opening.trial_balance', $unbalanced, $user, $sha->id);
    expect($badRun->error_rows)->toBeGreaterThan(0);

    // Balanced -> commits cleanly
    $balanced = writeMigrationAcceptanceCsv(
        ['cutover_date', 'account_code', 'debit', 'credit', 'memo'],
        [
            ['2026-07-01', '1010', '1000.00', '0.00', 'Cash'],
            ['2026-07-01', '3900', '0.00', '1000.00', 'Equity'],
        ],
    );
    $goodRun = $runner->commit('opening.trial_balance', $balanced, $user, $sha->id);
    expect($goodRun->status)->toBe(ImportRun::STATUS_COMPLETED);
});

test('3. cut-over check fails when stock value differs from GL by even 0.01 and passes when fixed', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $prodId = (int) DB::table('products')->value('id');

    $invAcct = DB::table('accounts')->insertGetId(['code' => '1200', 'name' => 'Inventory', 'type' => 'asset', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $eqAcct = DB::table('accounts')->insertGetId(['code' => '3900', 'name' => 'Opening Equity', 'type' => 'equity', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

    // Ensure seeded products have valid weights so master-data gate passes cleanly
    DB::table('products')->whereNull('weight_kg')->update(['weight_kg' => '12.000']);
    DB::table('products')->where('is_returnable', true)->update(['is_returnable' => false]);

    // Stock value = 5000.01 vs GL 1200 = 5000.00 (0.01 variance!)
    DB::table('inventory_costs')->insert([
        'branch_id' => $sha->id,
        'product_id' => $prodId,
        'qty_on_hand_units' => 500,
        'total_cost_etb' => '5000.01',
        'weighted_avg_unit_cost' => '10.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $jid = DB::table('journals')->insertGetId([
        'journal_no' => 'JE-CUT-001',
        'branch_id' => $sha->id,
        'date' => '2026-07-01',
        'status' => 'posted',
        'total_debit' => '5000.00',
        'total_credit' => '5000.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('journal_lines')->insert([
        ['journal_id' => $jid, 'branch_id' => $sha->id, 'account_id' => $invAcct, 'debit' => '5000.00', 'credit' => '0.00', 'created_at' => now()],
        ['journal_id' => $jid, 'branch_id' => $sha->id, 'account_id' => $eqAcct, 'debit' => '0.00', 'credit' => '5000.00', 'created_at' => now()],
    ]);

    // 0.01 difference -> erp:cutover:check FAILS
    $this->artisan('erp:cutover:check', ['branch' => 'SHA'])->assertFailed();

    // Fix stock value to 5000.00 -> erp:cutover:check PASSES
    DB::table('inventory_costs')->where('branch_id', $sha->id)->where('product_id', $prodId)->update(['total_cost_etb' => '5000.00']);
    $this->artisan('erp:cutover:check', ['branch' => 'SHA'])->assertSuccessful();
});

test('4. re-running an import changes nothing and OpeningBalance documents cannot be edited', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);
    $user = User::factory()->create();

    DB::table('accounts')->insert([
        ['code' => '1010', 'name' => 'Cash', 'type' => 'asset', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ['code' => '3900', 'name' => 'Opening Equity', 'type' => 'equity', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $csv = writeMigrationAcceptanceCsv(
        ['cutover_date', 'account_code', 'offset_account_code', 'reference_no', 'amount'],
        [['2026-07-01', '1010', '3900', 'OPEN-IDEMP-01', '25000.00']],
    );

    /** @var ImportRunnerContract $runner */
    $runner = app(ImportRunnerContract::class);
    $runner->commit('opening.bank_cash_balances', $csv, $user, $sha->id);
    $countAfterFirst = OpeningBalance::withoutGlobalScopes()->count();
    $journalCountAfterFirst = DB::table('journals')->count();

    // Re-run changes nothing
    $runner->commit('opening.bank_cash_balances', $csv, $user, $sha->id);
    expect(OpeningBalance::withoutGlobalScopes()->count())->toBe($countAfterFirst);
    expect(DB::table('journals')->count())->toBe($journalCountAfterFirst);

    // OpeningBalance cannot be edited
    /** @var OpeningBalance $doc */
    $doc = OpeningBalance::withoutGlobalScopes()->firstOrFail();
    expect(fn () => $doc->update(['amount_etb' => '1.00']))->toThrow(ImmutableDocumentException::class);
});

test('5. late entry preserves original document number and date and is reported', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create();

    /** @var CutoverServiceContract $cutover */
    $cutover = app(CutoverServiceContract::class);
    $entry = $cutover->recordDowntimeEntry(
        branchId: $sha->id,
        documentType: 'goods_receipt',
        originalNumber: 'MANUAL-GRN-777',
        originalDate: '2026-07-01',
        reason: 'Network outage during parallel run',
        actor: $user,
        enteredAt: CarbonImmutable::parse('2026-07-05 14:00:00'),
    );

    expect($entry->original_number)->toBe('MANUAL-GRN-777');
    expect($entry->original_date->toDateString())->toBe('2026-07-01');
    expect($entry->within_24h)->toBeFalse();
});
