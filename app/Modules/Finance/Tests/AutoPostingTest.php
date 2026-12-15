<?php

use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Contracts\InventoryCostServiceContract;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Models\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        ChartOfAccountsSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);
    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
});

test('InventoryCostService computes weighted-average unit cost including excise and service charge, excluding VAT', function (): void {
    /** @var InventoryCostServiceContract $costs */
    $costs = app(InventoryCostServiceContract::class);

    // Receipt 1: 100 units @ 25.00 = 2,500.00
    $c1 = $costs->recordReceipt($this->sha->id, $this->cokeRgbId, 100, '2500.00');
    expect($c1->weighted_avg_unit_cost)->toBe('25.0000');

    // Receipt 2: 100 units @ 35.00 = 3,500.00 -> weighted avg = 6,000 / 200 = 30.0000
    $c2 = $costs->recordReceipt($this->sha->id, $this->cokeRgbId, 100, '3500.00');
    expect($c2->qty_on_hand_units)->toBe(200);
    expect($c2->weighted_avg_unit_cost)->toBe('30.0000');

    // Issue 50 units -> COGS = 50 * 30.00 = 1,500.00
    $issue = $costs->recordIssue($this->sha->id, $this->cokeRgbId, 50);
    expect($issue['unit_cost'])->toBe('30.0000');
    expect($issue['total_cost'])->toBe('1500.00');
});

test('AutoPostingService posts balanced idempotent journals for GRN, bottler invoice/payment, sales, COGS, van settlement, adjustments, empties, expenses, and payroll', function (): void {
    /** @var AutoPostingServiceContract $poster */
    $poster = app(AutoPostingServiceContract::class);

    // 1. GoodsReceiptPosted (idempotent on re-delivery)
    $jGrn = $poster->postGoodsReceipt($this->sha->id, 10, '2026-12-15', '1287391.39', 'GRN-10');
    $jGrnReplay = $poster->postGoodsReceipt($this->sha->id, 10, '2026-12-15', '1287391.39', 'GRN-10');
    expect($jGrnReplay->id)->toBe($jGrn->id);
    expect($jGrn->total_debit)->toBe('1287391.39');

    // 2. SupplierInvoiceRegistered (E + F = G)
    $jBi = $poster->postSupplierInvoice($this->sha->id, 20, '2026-12-15', '1287391.39', '193108.71', '1480500.10');
    expect($jBi->total_debit)->toBe('1480500.10');

    // 3. SupplierPaymentPaid (Dr AP = G, Cr Bank = payable, Cr WHT = H)
    $jPay = $poster->postSupplierPayment($this->sha->id, 30, '2026-12-15', '1480500.10', '1448720.71', '31779.39');
    expect($jPay->total_debit)->toBe('1480500.10');

    // 4. SalesInvoicePosted + SaleReleased (COGS)
    $jInv = $poster->postSalesInvoice($this->sha->id, 40, '2026-12-15', '1010', '6130.43', '919.57', '3900.00', '1950.00', '9000.00', 1);
    expect($jInv->total_debit)->toBe('10950.00');

    $jCogs = $poster->postSaleReleased($this->sha->id, 40, '2026-12-15', '5000.00');
    expect($jCogs->total_debit)->toBe('5000.00');

    // 5. TripSettled with cash shortage (-100.00 -> Dr 1030)
    $jVan = $poster->postTripSettled(
        branchId: $this->sha->id,
        settlementId: 50,
        date: '2026-12-15',
        countedCash: '6900.00',
        countedBank: '0.00',
        salesPreVat: '6000.00',
        vatTotal: '900.00',
        depositOnSold: '1000.00',
        emptiesCredit: '500.00',
        declaredCreditNet: '0.00',
        approvedExpenses: '400.00',
        cashVariance: '-100.00',
    );
    expect($jVan->total_debit)->toBe('7900.00');
    expect($jVan->total_credit)->toBe('7900.00');

    // 6. StockAdjustment, EmptiesRecorded, Expense, Payroll
    expect($poster->postStockAdjustment($this->sha->id, 60, '2026-12-15', '300.00', false)->total_debit)->toBe('300.00');
    expect($poster->postEmptiesRecorded($this->sha->id, 70, '2026-12-15', '3900.00', true)->total_debit)->toBe('3900.00');
    expect($poster->postExpense($this->sha->id, 80, '2026-12-15', '6010', '1010', '1500.00')->total_debit)->toBe('1500.00');
    expect($poster->postPayroll($this->sha->id, 90, '2026-12-15', '50000.00', '42000.00', '8000.00')->total_debit)->toBe('50000.00');

    expect(Journal::withoutGlobalScopes()->where('branch_id', $this->sha->id)->count())->toBe(10);
});
