<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Finance\Contracts\LedgerAndBankingServiceContract;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Models\FixedAsset;
use App\Modules\Finance\Models\OperatingExpense;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $bankId = (int) DB::table('banks')->value('id');
    $this->bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'CBO Shashemene',
        'account_no' => '1000888777',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->seed([ChartOfAccountsSeeder::class]);

    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->cashier = User::factory()->create();
    $this->finance = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-FIN-01',
        'name' => 'Shashemene Hotel',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '100000.00',
        'terms_days' => 14,
        'created_by' => $this->gm->id,
    ]);
});

test('Finance confirms customer bank payment with SoD, updates cashbook, and reconciles bank statement lines', function (): void {
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);
    /** @var LedgerAndBankingServiceContract $banking */
    $banking = app(LedgerAndBankingServiceContract::class);

    $bankReceipt = $collections->recordReceipt(
        $this->sha->id,
        $this->customer->id,
        'bank',
        '15000.00',
        $this->cashier,
        ['bank_account_id' => $this->bankAccountId, 'transaction_ref' => 'TXN-FIN-001'],
    );

    // SoD Rule 4: cashier who recorded it cannot confirm it
    expect(fn () => $banking->confirmCustomerBankPayment($bankReceipt['payment_id'], $this->cashier))
        ->toThrow(DomainException::class, 'SoD Rule 4');

    // Finance confirms -> posts bank journal
    $confirmed = $banking->confirmCustomerBankPayment($bankReceipt['payment_id'], $this->finance);
    expect($confirmed['status'])->toBe('confirmed');

    // Cashbook shows 15,000.00 closing balance on this bank account
    $cb = $banking->cashbook($this->sha->id, $this->bankAccountId);
    expect($cb['closing_balance'])->toBe('15000.00');

    // Bank reconciliation: 15,000.00 matches journal line, 250.00 bank charge is unmatched
    $rec = $banking->importAndReconcileBankStatement($this->sha->id, $this->bankAccountId, [
        ['statement_date' => '2026-12-15', 'reference' => 'TXN-FIN-001', 'amount' => '15000.00'],
        ['statement_date' => '2026-12-15', 'reference' => 'CHG-001', 'amount' => '-250.00'],
    ], $this->finance);

    expect($rec['imported'])->toBe(2);
    expect($rec['matched'])->toBe(1);
    expect($rec['unmatched_count'])->toBe(1);
    expect($rec['unmatched_total_etb'])->toBe('-250.00');
});

test('operating expenses enforce SoD and post journals, and fixed assets post monthly straight-line depreciation', function (): void {
    /** @var LedgerAndBankingServiceContract $banking */
    $banking = app(LedgerAndBankingServiceContract::class);

    $exp = $banking->createExpense(
        $this->sha->id,
        'fuel',
        '1200.00',
        'Generator diesel',
        $this->cashier,
        '6010',
        'petty_cash',
        'receipts/gen.jpg',
    );
    expect($exp->status)->toBe(OperatingExpense::STATUS_DRAFT);

    // Creator cannot approve
    expect(fn () => $banking->approveAndPostExpense($exp, $this->cashier))
        ->toThrow(Exception::class);

    // Finance approves & posts
    $posted = $banking->approveAndPostExpense($exp, $this->finance, '2026-12-15');
    expect($posted->status)->toBe(OperatingExpense::STATUS_POSTED);
    expect($posted->journal_id)->not->toBeNull();

    // Fixed asset depreciation: cost 120,000, salvage 0, 60 months -> 2,000.00/month
    FixedAsset::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'asset_code' => 'FA-SHA-01',
        'name' => 'Forklift 3T',
        'category' => 'equipment',
        'acquisition_date' => '2026-01-01',
        'cost' => '120000.00',
        'salvage_value' => '0.00',
        'useful_life_months' => 60,
    ]);

    $dep = $banking->postMonthlyDepreciation($this->sha->id, '2026-12-15', $this->finance);
    expect($dep['assets_depreciated'])->toBe(1);
    expect($dep['total_depreciation_etb'])->toBe('2000.00');
    expect($dep['journal_id'])->not->toBeNull();
});
