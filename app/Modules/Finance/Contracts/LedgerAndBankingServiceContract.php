<?php

namespace App\Modules\Finance\Contracts;

use App\Models\User;
use App\Modules\Finance\Models\OperatingExpense;

interface LedgerAndBankingServiceContract
{
    /**
     * Payables summary for a branch: total invoiced (G), withholding payable (H), paid, and open AP.
     *
     * @return array{total_invoiced: string, total_withholding: string, total_paid: string, open_payable: string}
     */
    public function payablesSummary(int $branchId): array;

    /**
     * Cashbook entries for cash (1010) or a specific bank account with running balance.
     *
     * @return array{account_code: string, closing_balance: string, entries: list<array{journal_no: string, date: string, memo: ?string, debit: string, credit: string, running_balance: string}>}
     */
    public function cashbook(int $branchId, ?int $bankAccountId = null, ?string $fromDate = null, ?string $toDate = null): array;

    /**
     * Import bank statement lines and reconcile against journal lines; returns matched count and unmatched differences.
     *
     * @param  list<array{statement_date: string, reference: string, description?: ?string, amount: string}>  $lines
     * @return array{imported: int, matched: int, unmatched_count: int, unmatched_total_etb: string}
     */
    public function importAndReconcileBankStatement(int $branchId, int $bankAccountId, array $lines, User $actor): array;

    /**
     * Finance queue: confirm an unconfirmed customer bank payment (enforces SoD: creator/receiver cannot confirm).
     *
     * @return array{payment_id: int, status: string, allocated_total: string}
     */
    public function confirmCustomerBankPayment(int $paymentId, User $financeUser): array;

    /**
     * Record a draft operating/petty-cash expense.
     */
    public function createExpense(
        int $branchId,
        string $category,
        string $amount,
        string $description,
        User $creator,
        string $accountCode = '6070',
        string $paymentMethod = 'petty_cash',
        ?string $receiptAttachment = null,
    ): OperatingExpense;

    /**
     * Approve and post an operating expense (enforces SoD: creator cannot approve).
     */
    public function approveAndPostExpense(OperatingExpense $expense, User $approver, ?string $postDate = null): OperatingExpense;

    /**
     * Verify 4-way match (signed PO, delivery note, GRN, supplier invoice) and SoD before approving supplier payment.
     *
     * @return array{matched: bool, issues: list<string>}
     */
    public function verifyFourWayMatchForSupplierPayment(int $branchId, int $supplierInvoiceId, User $approver): array;

    /**
     * Post monthly straight-line depreciation for active fixed assets in a branch.
     *
     * @return array{assets_depreciated: int, total_depreciation_etb: string, journal_id: ?int}
     */
    public function postMonthlyDepreciation(int $branchId, string $date, User $actor): array;
}
