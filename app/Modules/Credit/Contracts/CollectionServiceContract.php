<?php

namespace App\Modules\Credit\Contracts;

use App\Models\User;
use App\Modules\Credit\Models\Cheque;

interface CollectionServiceContract
{
    /**
     * Record a receipt for old customer debts (cash, bank, or cheque).
     * Allocates to oldest open invoices first unless manual_allocations + allocation_reason are provided.
     *
     * @param  array{
     *     bank_account_id?: int|null,
     *     transaction_ref?: string|null,
     *     cheque_no?: string|null,
     *     bank?: string|null,
     *     due_date?: string|null,
     *     manual_allocations?: list<array{invoice_id: int, amount: string}>|null,
     *     allocation_reason?: string|null,
     *     notes?: string|null,
     * }  $options
     * @return array{
     *     payment_id: int,
     *     payment_no: string,
     *     status: string,
     *     cheque_id: ?int,
     *     allocated_total: string,
     *     allocations: list<array{invoice_id: int, amount: string}>,
     * }
     */
    public function recordReceipt(
        int $branchId,
        int $customerId,
        string $method,
        string $amount,
        User $cashier,
        array $options = [],
    ): array;

    /**
     * Finance confirms an unconfirmed bank receipt, triggering allocation and potential unblocking.
     *
     * @return array{
     *     payment_id: int,
     *     status: string,
     *     allocated_total: string,
     *     allocations: list<array{invoice_id: int, amount: string}>,
     * }
     */
    public function confirmBankReceipt(int $paymentId, User $financeUser): array;

    public function depositCheque(Cheque $cheque, User $actor): Cheque;

    public function clearCheque(Cheque $cheque, User $actor): Cheque;

    public function bounceCheque(Cheque $cheque, string $reason, User $actor, bool $blockCustomer = true): Cheque;

    /**
     * Named list of active authorised collectors for a customer (shown to cashier for ID check).
     *
     * @return list<array{id: int, name: string, id_number: ?string, phone: ?string}>
     */
    public function activeCollectors(int $customerId): array;
}
