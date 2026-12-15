<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\MonthEndClose;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
        ChartOfAccountsSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $this->kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $this->gm = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $this->gm->id,
        'role_id' => $gmRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

test('trial balance, income statement, balance sheet, cash flow, and tax reports compute accurately per branch and consolidated', function (): void {
    /** @var AutoPostingServiceContract $poster */
    $poster = app(AutoPostingServiceContract::class);
    /** @var FinancialReportingServiceContract $reports */
    $reports = app(FinancialReportingServiceContract::class);

    // Shashemene: sale 10,000 + 1,500 VAT = 11,500 cash; COGS 6,000
    $poster->postSalesInvoice($this->sha->id, 1, '2026-12-10', '1010', '10000.00', '1500.00', '0.00', '0.00', '11500.00');
    $poster->postSaleReleased($this->sha->id, 1, '2026-12-10', '6000.00');

    // Kofele: sale 4,000 + 600 VAT = 4,600 cash; COGS 2,500
    $poster->postSalesInvoice($this->kof->id, 2, '2026-12-11', '1010', '4000.00', '600.00', '0.00', '0.00', '4600.00');
    $poster->postSaleReleased($this->kof->id, 2, '2026-12-11', '2500.00');

    // Shashemene branch reports
    $shaTb = $reports->trialBalance($this->sha->id, '2026-12-31');
    expect($shaTb['balanced'])->toBeTrue();
    expect($shaTb['total_debit'])->toBe('17500.00');

    $shaIs = $reports->incomeStatement($this->sha->id, '2026-12-01', '2026-12-31');
    expect($shaIs['total_income'])->toBe('10000.00');
    expect($shaIs['total_expenses'])->toBe('6000.00');
    expect($shaIs['net_profit'])->toBe('4000.00');

    $shaBs = $reports->balanceSheet($this->sha->id, '2026-12-31');
    expect($shaBs['balanced'])->toBeTrue();
    expect($shaBs['current_earnings'])->toBe('4000.00');

    // Consolidated reports (SHA + KOF)
    $consIs = $reports->incomeStatement(null, '2026-12-01', '2026-12-31');
    expect($consIs['total_income'])->toBe('14000.00');
    expect($consIs['total_expenses'])->toBe('8500.00');
    expect($consIs['net_profit'])->toBe('5500.00');

    $consTax = $reports->taxReports(null, '2026-12-01', '2026-12-31');
    expect($consTax['output_vat'])->toBe('2100.00');
    expect($consTax['net_vat_payable'])->toBe('2100.00');

    $consCf = $reports->cashFlowSummary(null, '2026-12-01', '2026-12-31');
    expect($consCf['net_cash_flow'])->toBe('16100.00');
});

test('month-end close requires all 4 checklist items before signing off and locking the fiscal period', function (): void {
    /** @var FinancialReportingServiceContract $reports */
    $reports = app(FinancialReportingServiceContract::class);
    /** @var FiscalPeriod $dec */
    $dec = FiscalPeriod::query()->where('period_no', 12)->firstOrFail();

    // Missing bank reconciliation -> rejected
    expect(fn () => $reports->completeMonthEndClose($dec, $this->sha->id, [
        'supplier_accounts_reconciled' => true,
        'stock_value_reconciled' => true,
        'empties_value_reconciled' => true,
        'bank_balances_reconciled' => false,
    ], $this->gm))->toThrow(DomainException::class, 'bank_balances_reconciled');

    // All 4 items reconciled -> signed off & period locked
    $close = $reports->completeMonthEndClose($dec, $this->sha->id, [
        'supplier_accounts_reconciled' => true,
        'stock_value_reconciled' => true,
        'empties_value_reconciled' => true,
        'bank_balances_reconciled' => true,
    ], $this->gm, 'December close completed');

    expect($close->status)->toBe(MonthEndClose::STATUS_SIGNED_OFF);
    expect($dec->refresh()->status)->toBe(FiscalPeriod::STATUS_LOCKED);
});
