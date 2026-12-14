<?php

namespace App\Modules\Purchasing\Contracts;

use App\Models\User;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;

interface SupplierPaymentServiceContract
{
    public function create(
        SupplierInvoice $invoice,
        string $method,
        ?int $bankAccountId,
        ?string $transactionRef,
        User $creator,
        ?string $notes = null,
    ): SupplierPayment;

    public function approve(SupplierPayment $payment, User $approver): SupplierPayment;

    public function markPaid(SupplierPayment $payment, User $user): SupplierPayment;

    /**
     * Monthly supplier reconciliation comparing append-only `supplier_ledger` against Finance's typed bottler statement.
     *
     * @return array{
     *     year_month: string,
     *     ledger: array{opening: string, invoices: string, credits: string, payments: string, withholding: string, payments_and_withholding: string, closing: string},
     *     statement: array{opening: string, invoices: string, credits: string, payments: string, closing: string},
     *     differences: array{opening: string, invoices: string, credits: string, payments: string, closing: string},
     * }
     */
    public function reconcileMonth(
        int $branchId,
        int $supplierId,
        string $yearMonth,
        string $statementOpening = '0.00',
        string $statementInvoices = '0.00',
        string $statementCredits = '0.00',
        string $statementPayments = '0.00',
        string $statementClosing = '0.00',
    ): array;
}
