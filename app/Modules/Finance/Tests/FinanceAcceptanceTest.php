<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use App\Modules\Finance\Contracts\InventoryCostServiceContract;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Contracts\LedgerAndBankingServiceContract;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\InventoryCost;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $this->kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $bankId = (int) DB::table('banks')->value('id');
    $this->bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'Awash Shashemene',
        'account_no' => '0130012345',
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

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUS-FIN-ACC',
        'name' => 'Rift Valley Hotel',
        'type' => 'account',
        'status' => 'active',
        'credit_limit' => '100000.00',
        'terms_days' => 14,
        'created_by' => $this->gm->id,
    ]);
});

test('purchase example posts exact bottler G/E/F/H journals idempotently', function (): void {
    /** @var AutoPostingServiceContract $poster */
    $poster = app(AutoPostingServiceContract::class);

    $jInv = $poster->postSupplierInvoice($this->sha->id, 101, '2026-12-10', '1287391.39', '193108.71', '1480500.10');
    $jInv2 = $poster->postSupplierInvoice($this->sha->id, 101, '2026-12-10', '1287391.39', '193108.71', '1480500.10');
    expect($jInv2->id)->toBe($jInv->id);
    expect($jInv->total_debit)->toBe('1480500.10');
    expect($jInv->total_credit)->toBe('1480500.10');

    $jPay = $poster->postSupplierPayment($this->sha->id, 201, '2026-12-11', '1480500.10', '1448720.71', '31779.39');
    $jPay2 = $poster->postSupplierPayment($this->sha->id, 201, '2026-12-11', '1480500.10', '1448720.71', '31779.39');
    expect($jPay2->id)->toBe($jPay->id);
    expect($jPay->total_debit)->toBe('1480500.10');
    expect($jPay->total_credit)->toBe('1480500.10');

    $tax = app(FinancialReportingServiceContract::class)->taxReports($this->sha->id, '2026-12-01', '2026-12-31');
    expect($tax['input_vat'])->toBe('193108.71');
    expect($tax['withholding_payable'])->toBe('31779.39');
});

test('sales example (net due 10,650.00 with deposit and empties credit) posts accurately, COGS uses weighted average, and stock valuation equals inventory account balance', function (): void {
    /** @var InventoryCostServiceContract $costs */
    $costs = app(InventoryCostServiceContract::class);
    /** @var AutoPostingServiceContract $poster */
    $poster = app(AutoPostingServiceContract::class);
    /** @var FinancialReportingServiceContract $reports */
    $reports = app(FinancialReportingServiceContract::class);

    // Receipt 1: 100 units @ 20.00 = 2,000.00; Receipt 2: 100 units @ 30.00 = 3,000.00 -> avg = 25.0000, total = 5,000.00
    $costs->recordReceipt($this->sha->id, $this->cokeRgbId, 100, '2000.00');
    $poster->postGoodsReceipt($this->sha->id, 1, '2026-12-01', '2000.00');

    $costs->recordReceipt($this->sha->id, $this->cokeRgbId, 100, '3000.00');
    $poster->postGoodsReceipt($this->sha->id, 2, '2026-12-02', '3000.00');

    // Sale: goods_pre_vat 7,565.22 + vat 1,134.78 = 8,700.00 + deposit 3,900.00 - empties_credit 1,950.00 = net_due 10,650.00
    $jSale = $poster->postSalesInvoice(
        $this->sha->id,
        301,
        '2026-12-10',
        '1010',
        '7565.22',
        '1134.78',
        '3900.00',
        '1950.00',
        '10650.00',
        $this->customer->id,
    );
    expect($jSale->total_debit)->toBe('12600.00');
    expect($jSale->total_credit)->toBe('12600.00');

    // Issue 80 units @ weighted-average 25.00 = 2,000.00 COGS -> remaining stock valuation = 3,000.00
    $cogs = $costs->recordIssue($this->sha->id, $this->cokeRgbId, 80);
    expect($cogs['total_cost'])->toBe('2000.00');
    $poster->postSaleReleased($this->sha->id, 301, '2026-12-10', $cogs['total_cost']);

    // Stock valuation report equals Inventory (1200) account balance (3,000.00)
    $stockVal = (string) InventoryCost::withoutGlobalScopes()
        ->where('branch_id', $this->sha->id)
        ->where('product_id', $this->cokeRgbId)
        ->value('total_cost_etb');

    $tb = $reports->trialBalance($this->sha->id, '2026-12-31');
    $invRow = collect($tb['accounts'])->firstWhere('code', '1200');
    $invGlBalance = (string) BigDecimal::of($invRow['debit'])->minus($invRow['credit'])->toScale(2);

    expect($invGlBalance)->toBe('3000.00');
    expect((string) BigDecimal::of($stockVal)->toScale(2))->toBe($invGlBalance);
});

test('consolidated reports equal sum of branches, bank reconciliation lists unmatched items & confirms payments, and locked period blocks posting', function (): void {
    /** @var AutoPostingServiceContract $poster */
    $poster = app(AutoPostingServiceContract::class);
    /** @var FinancialReportingServiceContract $reports */
    $reports = app(FinancialReportingServiceContract::class);
    /** @var CollectionServiceContract $collections */
    $collections = app(CollectionServiceContract::class);
    /** @var LedgerAndBankingServiceContract $banking */
    $banking = app(LedgerAndBankingServiceContract::class);

    $poster->postExpense($this->sha->id, 1, '2026-12-05', '6010', '1010', '1000.00');
    $poster->postExpense($this->kof->id, 2, '2026-12-05', '6010', '1010', '500.00');

    $shaExp = $reports->incomeStatement($this->sha->id, '2026-12-01', '2026-12-31')['total_expenses'];
    $kofExp = $reports->incomeStatement($this->kof->id, '2026-12-01', '2026-12-31')['total_expenses'];
    $consExp = $reports->incomeStatement(null, '2026-12-01', '2026-12-31')['total_expenses'];
    expect($consExp)->toBe((string) BigDecimal::of($shaExp)->plus($kofExp)->toScale(2));

    // Bank payment confirmation + reconciliation
    $rcp = $collections->recordReceipt($this->sha->id, $this->customer->id, 'bank', '8000.00', $this->cashier, [
        'bank_account_id' => $this->bankAccountId,
        'transaction_ref' => 'TXN-ACC-8000',
    ]);
    $banking->confirmCustomerBankPayment($rcp['payment_id'], $this->finance);
    expect(DB::table('payments')->where('id', $rcp['payment_id'])->value('status'))->toBe('confirmed');

    $rec = $banking->importAndReconcileBankStatement($this->sha->id, $this->bankAccountId, [
        ['statement_date' => '2026-12-15', 'reference' => 'TXN-ACC-8000', 'amount' => '8000.00'],
        ['statement_date' => '2026-12-15', 'reference' => 'FEE-01', 'amount' => '-100.00'],
    ], $this->finance);
    expect($rec['matched'])->toBe(1);
    expect($rec['unmatched_count'])->toBe(1);

    // Month-end close locks period -> subsequent posting rejected
    /** @var FiscalPeriod $dec */
    $dec = FiscalPeriod::query()->where('period_no', 12)->firstOrFail();
    $reports->completeMonthEndClose($dec, $this->sha->id, [
        'supplier_accounts_reconciled' => true,
        'stock_value_reconciled' => true,
        'empties_value_reconciled' => true,
        'bank_balances_reconciled' => true,
    ], $this->gm);

    expect(fn () => app(JournalServiceContract::class)->post($this->sha->id, '2026-12-28', [
        ['account_code' => '1010', 'debit' => '100.00'],
        ['account_code' => '4010', 'credit' => '100.00'],
    ], null, null, 'After lock', $this->gm))->toThrow(DomainException::class, 'locked');
});
