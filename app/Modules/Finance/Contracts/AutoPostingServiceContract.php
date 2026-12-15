<?php

namespace App\Modules\Finance\Contracts;

use App\Modules\Finance\Models\Journal;

interface AutoPostingServiceContract
{
    /**
     * GoodsReceiptPosted: Dr Inventory (1200), Cr GRNI (2020) at weighted-average landed cost.
     * Idempotent per (source_type='goods_receipt', source_id=$grnId).
     */
    public function postGoodsReceipt(int $branchId, int $grnId, string $date, string $landedCostExVat, string $memo = ''): Journal;

    /**
     * SupplierInvoiceRegistered: Dr GRNI (2020) = E, Dr Input VAT (1300) = F, Cr AP Bottler (2010) = G.
     */
    public function postSupplierInvoice(int $branchId, int $invoiceId, string $date, string $eExVat, string $fInputVat, string $gTotal, string $memo = ''): Journal;

    /**
     * SupplierPaymentPaid: Dr AP Bottler (2010) = G, Cr Bank = payable, Cr Withholding Payable (2110) = H.
     */
    public function postSupplierPayment(int $branchId, int $paymentId, string $date, string $gGross, string $payableBank, string $hWithholding, string $bankAccountCode = '1021', string $memo = ''): Journal;

    /**
     * SalesInvoicePosted: Dr Cash/AR/Prepaid = netDue, Dr Customer Deposits = emptiesCredit,
     * Cr Sales = goodsPreVat, Cr Output VAT = vatTotal, Cr Customer Deposits = depositTotal.
     */
    public function postSalesInvoice(
        int $branchId,
        int $invoiceId,
        string $date,
        string $settlementAccountCode,
        string $goodsPreVat,
        string $vatTotal,
        string $depositTotal,
        string $emptiesCreditTotal,
        string $netDue,
        ?int $customerId = null,
        string $memo = '',
    ): Journal;

    /**
     * SaleReleased: Dr COGS (5010), Cr Inventory (1200) at weighted-average cost.
     */
    public function postSaleReleased(int $branchId, int $releaseId, string $date, string $cogsTotal, string $memo = ''): Journal;

    /**
     * TripSettled: posts van settlement cash/bank/AR/expenses/empties/deposits/sales/VAT and routes cash variance to 1030 (shortage) or 4020 (surplus).
     */
    public function postTripSettled(
        int $branchId,
        int $settlementId,
        string $date,
        string $countedCash,
        string $countedBank,
        string $salesPreVat,
        string $vatTotal,
        string $depositOnSold,
        string $emptiesCredit,
        string $declaredCreditNet,
        string $approvedExpenses,
        string $cashVariance,
        string $memo = '',
    ): Journal;

    /**
     * StockAdjustmentPosted / Destruction: Dr/Cr Inventory (1200) vs Breakage/Write-offs (6060).
     */
    public function postStockAdjustment(int $branchId, int $adjustmentId, string $date, string $amountEtb, bool $isGain, string $memo = ''): Journal;

    /**
     * EmptiesRecorded: Dr/Cr Inventory Empties (1210) vs Customer Deposits (2200) at deposit value.
     */
    public function postEmptiesRecorded(int $branchId, int $docId, string $date, string $depositValueEtb, bool $isIn, string $memo = ''): Journal;

    /**
     * ExpensePosted: Dr Expense account, Cr Cash/Bank/Payable.
     */
    public function postExpense(int $branchId, int $expenseId, string $date, string $expenseAccountCode, string $paymentAccountCode, string $amountEtb, string $memo = ''): Journal;

    /**
     * PayrollPosted (Module 14): Dr Payroll Expense (6040), Cr Bank/Cash & Payroll Liabilities (2300).
     */
    public function postPayroll(int $branchId, int $payrollRunId, string $date, string $grossExpense, string $netPayable, string $liabilities, string $memo = ''): Journal;
}
