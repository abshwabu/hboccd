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
use App\Modules\Finance\Filament\Pages\BalanceSheetPage;
use App\Modules\Finance\Filament\Pages\IncomeStatementPage;
use App\Modules\Finance\Filament\Pages\TrialBalancePage;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\MonthEndClose;
use App\Modules\Finance\Services\OperationalAutoPostingSyncService;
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

test('OperationalAutoPostingSyncService syncs posted sales, supplier invoices, and supplier payments into Financial Statements', function (): void {
    $supplierId = (int) DB::table('suppliers')->insertGetId([
        'code' => 'EABSC',
        'name' => 'East Africa Bottling S.C.',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $supplierInvoiceId = (int) DB::table('supplier_invoices')->insertGetId([
        'branch_id' => $this->sha->id,
        'invoice_no' => 'SHA-BI-SYNC-01',
        'supplier_id' => $supplierId,
        'invoice_date' => '2026-12-15',
        'supplier_invoice_no' => 'BOTTLER-SYNC-01',
        'status' => 'approved',
        'total_a' => '8000.00',
        'total_b' => '1000.00',
        'total_c' => '0.00',
        'total_d' => '1000.00',
        'total_e' => '10000.00',
        'total_f' => '1500.00',
        'total_g' => '11500.00',
        'total_h' => '300.00',
        'total_i' => '11200.00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('supplier_payments')->insert([
        'branch_id' => $this->sha->id,
        'payment_no' => 'SHA-SP-SYNC-01',
        'supplier_id' => $supplierId,
        'supplier_invoice_id' => $supplierInvoiceId,
        'method' => 'bank',
        'amount_paid' => '11200.00',
        'withholding_amount' => '300.00',
        'status' => 'paid',
        'created_by' => $this->gm->id,
        'paid_at' => '2026-12-16 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $salesInvoiceId = (int) DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'SHA-INV-SYNC-01',
        'branch_id' => $this->sha->id,
        'channel' => 'depot',
        'status' => 'posted',
        'goods_pre_vat' => '20000.00',
        'vat_total' => '3000.00',
        'goods_incl_vat' => '23000.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '23000.00',
        'posted_at' => '2026-12-18 11:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('payments')->insert([
        'branch_id' => $this->sha->id,
        'payment_no' => 'SHA-RCP-SYNC-01',
        'invoice_id' => $salesInvoiceId,
        'method' => 'cash',
        'amount' => '23000.00',
        'status' => 'confirmed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $counts = app(OperationalAutoPostingSyncService::class)->syncAll($this->sha->id);
    expect($counts)->toBe(['sales' => 1, 'supplier_invoices' => 1, 'supplier_payments' => 1]);

    // Running syncAll a second time is strictly idempotent
    $countsAgain = app(OperationalAutoPostingSyncService::class)->syncAll($this->sha->id);
    expect($countsAgain)->toBe(['sales' => 0, 'supplier_invoices' => 0, 'supplier_payments' => 0]);

    /** @var FinancialReportingServiceContract $reports */
    $reports = app(FinancialReportingServiceContract::class);

    $tb = $reports->trialBalance($this->sha->id, '2026-12-31');
    expect($tb['balanced'])->toBeTrue();
    expect((float) $tb['total_debit'])->toBeGreaterThan(0);

    $pl = $reports->incomeStatement($this->sha->id, '2026-12-01', '2026-12-31');
    expect($pl['total_income'])->toBe('20000.00');

    $tax = $reports->taxReports($this->sha->id, '2026-12-01', '2026-12-31');
    expect($tax['output_vat'])->toBe('3000.00');
    expect($tax['input_vat'])->toBe('1500.00');
    expect($tax['net_vat_payable'])->toBe('1500.00');
    expect($tax['withholding_payable'])->toBe('300.00');
    expect($tax['excise_cost'])->toBe('1000.00');

    // Verify all 3 dedicated statement pages render & export CSV and PDF cleanly
    $this->actingAs($this->gm);
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $this->get('/admin/trial-balance')->assertSuccessful()->assertSee('Sales — Full Goods');
    $this->get('/admin/income-statement')->assertSuccessful()->assertSee('20,000.00');
    $this->get('/admin/balance-sheet')->assertSuccessful()->assertSee('Cash on Hand');

    $tbPage = new TrialBalancePage;
    $tbPage->asOfDate = '2026-12-31';
    expect($tbPage->exportCsv()->getStatusCode())->toBe(200);
    expect($tbPage->exportPdf()->getStatusCode())->toBe(200);

    $plPage = new IncomeStatementPage;
    $plPage->fromDate = '2026-12-01';
    $plPage->toDate = '2026-12-31';
    expect($plPage->exportCsv()->getStatusCode())->toBe(200);
    expect($plPage->exportPdf()->getStatusCode())->toBe(200);

    $bsPage = new BalanceSheetPage;
    $bsPage->asOfDate = '2026-12-31';
    expect($bsPage->exportCsv()->getStatusCode())->toBe(200);
    expect($bsPage->exportPdf()->getStatusCode())->toBe(200);
});
