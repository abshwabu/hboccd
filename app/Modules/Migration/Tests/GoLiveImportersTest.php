<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\Models\ImportRun;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Exceptions\ImmutableDocumentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, DocumentSequenceSeeder::class]);
});

function writeGoLiveCsv(array $headers, array $rows): string
{
    $path = sys_get_temp_dir().'/m18_'.uniqid().'.csv';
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

test('all master data and opening balance importers are registered and support template download', function (): void {
    /** @var ImportRegistryContract $registry */
    $registry = app(ImportRegistryContract::class);
    /** @var ImportRunnerContract $runner */
    $runner = app(ImportRunnerContract::class);

    $expectedTypes = [
        'catalog.products',
        'catalog.price_components',
        'catalog.price_lists',
        'catalog.returnables',
        'parties.customers',
        'parties.suppliers',
        'parties.banks_accounts',
        'warehouse.locations',
        'warehouse.opening_stock',
        'hr.employees',
        'fleet.vehicles',
        'finance.accounts',
        'opening.customer_invoices',
        'opening.customer_prepaid',
        'opening.empties_balances',
        'opening.supplier_balances',
        'opening.supplier_claims',
        'opening.bank_cash_balances',
        'opening.employee_loans',
        'opening.fixed_assets',
        'opening.trial_balance',
    ];

    foreach ($expectedTypes as $type) {
        expect($registry->get($type)->type())->toBe($type);
        expect($runner->exportTemplateCsv($type))->not->toBe('');
    }
});

test('master data (vehicles, accounts) and opening balances commit idempotently, reconcile, and enforce immutability', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);
    $user = User::factory()->create();

    /** @var ImportRunnerContract $runner */
    $runner = app(ImportRunnerContract::class);

    // 1. Chart of Accounts
    $acctCsv = writeGoLiveCsv(
        ['code', 'name', 'type', 'parent_code', 'is_postable', 'is_active'],
        [
            ['1010', 'Cash on Hand', 'asset', '', '1', '1'],
            ['3900', 'Opening Equity', 'equity', '', '1', '1'],
        ],
    );
    $acctRun = $runner->commit('finance.accounts', $acctCsv, $user, $sha->id);
    expect($acctRun->status)->toBe(ImportRun::STATUS_COMPLETED);
    expect($acctRun->summary['reconciliation']['rows_imported'])->toBe(2);

    // 2. Vehicles
    $vehCsv = writeGoLiveCsv(
        ['plate', 'type', 'make_model', 'capacity_units', 'capacity_kg', 'weight_limit_kg', 'odometer_km', 'insurance_expires_on', 'roadworthiness_expires_on', 'status'],
        [['ET-M18-001', 'van', 'Isuzu NPR', '3600', '4500.00', '5000.00', '1000', '2027-06-30', '2027-06-30', 'active']],
    );
    $vehRun = $runner->commit('fleet.vehicles', $vehCsv, $user, $sha->id);
    expect($vehRun->status)->toBe(ImportRun::STATUS_COMPLETED);
    expect($vehRun->summary['reconciliation']['rows_imported'])->toBe(1);

    // 3. Opening Bank/Cash Balance (commit + idempotent re-run)
    $cashCsv = writeGoLiveCsv(
        ['cutover_date', 'account_code', 'offset_account_code', 'reference_no', 'amount'],
        [['2026-07-01', '1010', '3900', 'OPEN-CASH-01', '50000.00']],
    );
    $cashRun1 = $runner->commit('opening.bank_cash_balances', $cashCsv, $user, $sha->id);
    expect($cashRun1->status)->toBe(ImportRun::STATUS_COMPLETED);
    expect($cashRun1->summary['reconciliation']['file_total'])->toBe('50000.00');
    expect($cashRun1->summary['reconciliation']['system_total'])->toBe('50000.00');

    // Re-running the same file is idempotent (still 1 journal, 1 OpeningBalance)
    $cashRun2 = $runner->commit('opening.bank_cash_balances', $cashCsv, $user, $sha->id);
    expect($cashRun2->status)->toBe(ImportRun::STATUS_COMPLETED);
    expect(DB::table('journals')->count())->toBe(1);
    expect(OpeningBalance::withoutGlobalScopes()->count())->toBe(1);

    // Posted OpeningBalance is immutable
    /** @var OpeningBalance $doc */
    $doc = OpeningBalance::withoutGlobalScopes()->firstOrFail();
    expect(fn () => $doc->update(['amount_etb' => '99999.00']))->toThrow(ImmutableDocumentException::class);

    // 4. Unbalanced Opening Trial Balance rejected on dry-run
    $badTbCsv = writeGoLiveCsv(
        ['cutover_date', 'account_code', 'debit', 'credit', 'memo'],
        [
            ['2026-07-01', '1010', '10000.00', '0.00', 'Cash'],
            ['2026-07-01', '3900', '0.00', '9000.00', 'Equity mismatch'],
        ],
    );
    $badTbRun = $runner->dryRun('opening.trial_balance', $badTbCsv, $user, $sha->id);
    expect($badTbRun->error_rows)->toBeGreaterThan(0);

    // 5. Balanced Opening Trial Balance commits cleanly
    $goodTbCsv = writeGoLiveCsv(
        ['cutover_date', 'account_code', 'debit', 'credit', 'memo'],
        [
            ['2026-07-01', '1010', '10000.00', '0.00', 'Cash'],
            ['2026-07-01', '3900', '0.00', '10000.00', 'Equity'],
        ],
    );
    $goodTbRun = $runner->commit('opening.trial_balance', $goodTbCsv, $user, $sha->id);
    expect($goodTbRun->status)->toBe(ImportRun::STATUS_COMPLETED);
    expect($goodTbRun->summary['reconciliation']['file_total'])->toBe('10000.00');
    expect($goodTbRun->summary['reconciliation']['system_total'])->toBe('10000.00');
});
