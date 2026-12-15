<?php

namespace App\Modules\Sales\Contracts;

use App\Models\User;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\QueueTicket;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;

interface DepotSalesServiceContract
{
    /**
     * 1. Counter check-in: issue a queue ticket (walk-ins MUST supply an ID number).
     */
    public function checkIn(
        int $branchId,
        ?int $customerId,
        ?string $walkInIdNumber,
        User $clerk,
    ): QueueTicket;

    /**
     * 2. Customer check: walk-ins get no credit; accounts show status, credit position, empties balance, active promotions.
     *
     * @return array<string, mixed>
     */
    public function customerCheck(int $branchId, ?int $customerId): array;

    /**
     * 3. Enter order with prices resolved from PriceResolver (never editable at counter),
     * apply PromotionApplier, and reserve stock FEFO via StockService::reserve.
     *
     * @param  array{
     *     branch_id: int,
     *     queue_ticket_id?: int|null,
     *     customer_id?: int|null,
     *     walk_in_name?: string|null,
     *     walk_in_id_number?: string|null,
     *     channel?: string,
     *     notes?: string|null,
     * }  $header
     * @param  list<array{product_id: int, qty_cases: int, qty_loose?: int}>  $lines
     */
    public function createOrder(array $header, array $lines, User $clerk): SalesOrder;

    /**
     * Record a price dispute note for the Sales Manager (prices remain unchanged at counter).
     */
    public function recordPriceDispute(SalesOrder $order, string $disputeNote, User $clerk): SalesOrder;

    /**
     * 4. Empties return at returns bay: reject broken & foreign, compute return slip, credit via EmptiesService::creditReturn.
     *
     * @param  list<array{
     *     product_id?: int|null,
     *     returnable_item_id?: int|null,
     *     qty_good: int,
     *     qty_damaged?: int,
     *     qty_foreign?: int,
     *     qty_broken?: int,
     * }>  $countedLines
     * @return array{credit_etb: string, rejected_qty: int, lines: list<array<string, mixed>>}
     */
    public function processEmptiesReturn(
        SalesOrder $order,
        array $countedLines,
        User $clerk,
    ): array;

    /**
     * 5. Generate three-line invoice (full goods + deposit - empties credit), store FS number, include account empties balance.
     */
    public function createInvoice(
        SalesOrder $order,
        ?string $fsNumber,
        string $emptiesCreditEtb,
        User $clerk,
    ): SalesInvoice;

    /**
     * 6. Record payment (cash, bank with account+ref, cheque for approved accounts, prepaid, or credit inside limit).
     *
     * @param  array{
     *     method: string,
     *     amount: string,
     *     bank_account_id?: int|null,
     *     transaction_ref?: string|null,
     *     notes?: string|null,
     * }  $data
     */
    public function recordPayment(SalesInvoice $invoice, array $data, User $cashier): Payment;

    /**
     * Finance marks an unconfirmed bank payment as confirmed against the bank statement.
     */
    public function confirmBankPayment(Payment $payment, User $financeUser): Payment;

    /**
     * Manager approves an exception to release goods on an unconfirmed bank payment (requires setting allow_unconfirmed_bank_release = true).
     */
    public function approveUnconfirmedBankReleaseException(SalesOrder $order, string $reason, User $manager): SalesOrder;

    /**
     * Manager approves a credit limit / overdue exception (approver must be different from order creator).
     */
    public function approveCreditException(SalesOrder $order, string $reason, User $manager): SalesOrder;

    /**
     * 8. Release goods: PickListFactory, CollectorGuard, customer delivery signoff, gate pass, stock issue, invoice posting, empties update.
     *
     * @param  array{
     *     collector_name?: string|null,
     *     collector_id_number?: string|null,
     *     id_checked: bool,
     *     vehicle_plate?: string|null,
     *     customer_signer_name?: string|null,
     *     loader_id?: int|null,
     *     checker_id?: int|null,
     *     security_officer_id?: int|null,
     * }  $releaseData
     * @return array{order: SalesOrder, invoice: SalesInvoice, gate_pass: GatePass}
     */
    public function releaseOrder(SalesOrder $order, array $releaseData, User $actor): array;

    /**
     * 9. List paid-but-uncollected orders still reserved, and optionally notify overdue uncollected ones.
     *
     * @return list<SalesOrder>
     */
    public function uncollectedPaidOrders(int $branchId, bool $onlyOverdue = false): array;

    /**
     * 10. Void/reverse an order or invoice (requires supervisor approval; creator cannot approve).
     */
    public function voidOrder(SalesOrder $order, string $reason, User $requester, User $supervisor): SalesOrder;

    /**
     * Handle a warehouse short-pick on a depot sales order: updates order notes, notifies Order Desk,
     * and records a documented invoice credit/adjustment path without external modules editing invoices directly.
     */
    public function adjustForShortPick(
        int $salesOrderId,
        int $productId,
        int $shortUnits,
        string $shortReason,
        User $actor,
    ): void;

    /**
     * Create and post a van_credit sales invoice from a Module 11 credit sale declaration.
     *
     * @param  array{
     *     branch_id: int,
     *     customer_id: int,
     *     goods_pre_vat: string,
     *     vat_total: string,
     *     goods_incl_vat: string,
     *     deposit_total: string,
     *     empties_credit_total: string,
     *     net_due: string,
     *     supporting_invoice_no?: string|null,
     *     notes?: string|null,
     * }  $payload
     * @return array{invoice_id: int, invoice_no: string}
     */
    public function createVanCreditInvoice(array $payload, User $actor): array;
}
