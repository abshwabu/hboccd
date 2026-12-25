<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Finance\Filament\Pages\BankStatementPage;
use App\Modules\Finance\Models\BankStatementLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('bank statement page stores credit/debit, filters by bank and date, computes exact totals, and exports filtered CSV', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create();
    $roleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $roleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cbeBankId = DB::table('banks')->insertGetId([
        'code' => 'CBE',
        'name' => 'Commercial Bank of Ethiopia',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $awashBankId = DB::table('banks')->insertGetId([
        'code' => 'AWASH',
        'name' => 'Awash Bank',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cbeId = DB::table('bank_accounts')->insertGetId([
        'branch_id' => $sha->id,
        'bank_id' => $cbeBankId,
        'account_name' => 'CBE Main',
        'account_no' => '1000123456',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $awashId = DB::table('bank_accounts')->insertGetId([
        'branch_id' => $sha->id,
        'bank_id' => $awashBankId,
        'account_name' => 'Awash Ops',
        'account_no' => '0132099999',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    BankStatementLine::withoutGlobalScopes()->create([
        'branch_id' => $sha->id,
        'bank_account_id' => $cbeId,
        'sender_name' => 'Abebe Kebede',
        'statement_date' => '2026-12-10',
        'reference' => 'FT-CBE-001',
        'amount' => '15000.00',
        'credit' => '15000.00',
        'debit' => '0.00',
    ]);

    BankStatementLine::withoutGlobalScopes()->create([
        'branch_id' => $sha->id,
        'bank_account_id' => $cbeId,
        'sender_name' => 'EABSC Bottler',
        'statement_date' => '2026-12-15',
        'reference' => 'FT-CBE-002',
        'amount' => '-4500.00',
        'credit' => '0.00',
        'debit' => '4500.00',
    ]);

    BankStatementLine::withoutGlobalScopes()->create([
        'branch_id' => $sha->id,
        'bank_account_id' => $awashId,
        'sender_name' => 'Tigist Alemu',
        'statement_date' => '2026-12-12',
        'reference' => 'FT-AW-001',
        'amount' => '8000.00',
        'credit' => '8000.00',
        'debit' => '0.00',
    ]);

    $this->actingAs($owner);
    expect(BankStatementPage::canAccess())->toBeTrue();

    // Unfiltered totals
    $page = new BankStatementPage;
    $all = $page->getStatementDataProperty();
    expect($all['rows'])->toHaveCount(3);
    expect($all['total_credit'])->toBe('23000.00');
    expect($all['total_debit'])->toBe('4500.00');
    expect($all['net'])->toBe('18500.00');

    // Filtered by CBE + date range
    $page->filterBankAccountId = $cbeId;
    $page->filterDateFrom = '2026-12-01';
    $page->filterDateTo = '2026-12-31';
    $filtered = $page->getStatementDataProperty();
    expect($filtered['rows'])->toHaveCount(2);
    expect($filtered['total_credit'])->toBe('15000.00');
    expect($filtered['total_debit'])->toBe('4500.00');
    expect($filtered['net'])->toBe('10500.00');

    // Exported CSV reflects the active bank & date filters
    $response = $page->exportFilteredCsv();
    ob_start();
    $response->sendContent();
    $csv = (string) ob_get_clean();

    expect($csv)->toContain('FT-CBE-001')
        ->toContain('FT-CBE-002')
        ->toContain('Abebe Kebede')
        ->toContain('15000.00')
        ->toContain('4500.00')
        ->toContain('TOTAL')
        ->not->toContain('FT-AW-001');

    // Filtered by Credited only (Money In)
    $page->filterBankAccountId = null;
    $page->filterBankId = $cbeBankId;
    $page->filterDirection = 'credit';
    $creditsOnly = $page->getStatementDataProperty();
    expect($creditsOnly['rows'])->toHaveCount(1);
    expect($creditsOnly['rows'][0]['reference'])->toBe('FT-CBE-001');
    expect($creditsOnly['total_credit'])->toBe('15000.00');
    expect($creditsOnly['total_debit'])->toBe('0.00');

    // Filtered by Debited only (Money Out)
    $page->filterDirection = 'debit';
    $debitsOnly = $page->getStatementDataProperty();
    expect($debitsOnly['rows'])->toHaveCount(1);
    expect($debitsOnly['rows'][0]['reference'])->toBe('FT-CBE-002');
    expect($debitsOnly['total_credit'])->toBe('0.00');
    expect($debitsOnly['total_debit'])->toBe('4500.00');
});
