<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Events\SupplierPaymentPaid;
use App\Modules\Purchasing\Models\CreditNote;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierLedgerEntry;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SupplierPaymentService implements SupplierPaymentServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    public function create(
        SupplierInvoice $invoice,
        string $method,
        ?int $bankAccountId,
        ?string $transactionRef,
        User $creator,
        ?string $notes = null,
    ): SupplierPayment {
        if ($invoice->status !== SupplierInvoice::STATUS_APPROVED) {
            throw new DomainException("Supplier payment requires an approved invoice (current status: {$invoice->status}).");
        }

        if (! $this->access->can($creator, 'purchasing.bottler_invoices.create', $invoice->branch_id)
            && ! $this->access->can($creator, 'finance.receipts.create', $invoice->branch_id)) {
            throw new AuthorizationException('You do not have permission to create supplier payments.');
        }

        if (! in_array($method, SupplierPayment::METHODS, true)) {
            throw new InvalidArgumentException("Invalid payment method [{$method}]. Allowed: cash, bank, cheque.");
        }

        if (in_array($method, [SupplierPayment::METHOD_BANK, SupplierPayment::METHOD_CHEQUE], true)) {
            if ($bankAccountId === null || trim((string) $transactionRef) === '') {
                throw new InvalidArgumentException('Bank and cheque supplier payments require both a bank account and a transaction/cheque reference.');
            }
        }

        // SoD Rule 3: receiver cannot pay the supplier invoice
        $poChainKey = $invoice->po_id !== null ? "po:{$invoice->po_id}" : "supplier_invoice:{$invoice->id}";
        $this->sod->assert($creator, SodActions::SUPPLIER_INVOICE_PAY, $poChainKey);

        // Payable = G - H (exact total_i) minus any credit notes applied to this invoice
        $grossG = Rounding::money($invoice->total_g);
        $whtH = Rounding::money($invoice->total_h);
        $appliedCredits = BigDecimal::of('0.00');

        foreach (CreditNote::withoutGlobalScopes()->where('applied_to_invoice_id', $invoice->id)->pluck('amount') as $cnAmt) {
            $appliedCredits = $appliedCredits->plus(Rounding::money((string) $cnAmt));
        }

        $payable = Rounding::money($grossG->minus($whtH)->minus($appliedCredits));
        if ($payable->isNegative()) {
            $payable = BigDecimal::of('0.00');
        }

        return DB::transaction(function () use (
            $invoice,
            $method,
            $bankAccountId,
            $transactionRef,
            $creator,
            $payable,
            $whtH,
            $poChainKey,
            $notes,
        ): SupplierPayment {
            $branchCode = (string) (DB::table('branches')->where('id', $invoice->branch_id)->value('code') ?? 'BR');
            $nextSeq = SupplierPayment::withoutGlobalScopes()->where('branch_id', $invoice->branch_id)->count() + 1;
            $paymentNo = sprintf('%s-SP-%06d', $branchCode, $nextSeq);

            /** @var SupplierPayment $payment */
            $payment = SupplierPayment::withoutGlobalScopes()->create([
                'branch_id' => $invoice->branch_id,
                'payment_no' => $paymentNo,
                'supplier_id' => $invoice->supplier_id,
                'supplier_invoice_id' => $invoice->id,
                'method' => $method,
                'bank_account_id' => $bankAccountId,
                'transaction_ref' => $transactionRef !== null ? trim($transactionRef) : null,
                'amount_paid' => (string) $payable,
                'withholding_amount' => (string) $whtH,
                'status' => SupplierPayment::STATUS_CREATED,
                'created_by' => $creator->id,
                'notes' => $notes,
            ]);

            // Record SoD Rule 3 (supplier_invoice.pay) and Rule 4 (payment.create)
            $this->sod->assertAndRecord($creator, SodActions::SUPPLIER_INVOICE_PAY, $poChainKey, $payment);
            $this->sod->assertAndRecord($creator, SodActions::PAYMENT_CREATE, "supplier_payment:{$payment->id}", $payment);

            app(WorkflowNotificationService::class)->notifyRoles(
                branchId: $payment->branch_id,
                roleNames: WorkflowNotificationService::MANAGER_AND_ADMIN_ROLES,
                title: "Supplier Payment Awaiting Approval: {$payment->payment_no}",
                body: "Payment {$payment->payment_no} for Invoice {$invoice->supplier_invoice_no} (ETB {$payment->amount_paid}) was created and needs Manager/Admin approval.",
                actionLabel: 'Review & Approve Payment',
                actionUrl: url('/admin/supplier-payments'),
                excludeUserId: $creator->id,
                color: 'warning',
            );

            return $payment;
        });
    }

    public function approve(SupplierPayment $payment, User $approver): SupplierPayment
    {
        if ($payment->status !== SupplierPayment::STATUS_CREATED) {
            throw new DomainException("Only created supplier payments can be approved (current status: {$payment->status}).");
        }

        if (! $this->access->can($approver, 'purchasing.bottler_invoices.approve', $payment->branch_id)
            && ! $this->access->can($approver, 'finance.receipts.approve', $payment->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve supplier payments.');
        }

        // SoD Rule 4: payment creator cannot approve it
        $this->sod->assertAndRecord($approver, SodActions::PAYMENT_APPROVE, "supplier_payment:{$payment->id}", $payment);

        $payment->forceFill([
            'status' => SupplierPayment::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        $approved = $payment->refresh();

        app(WorkflowNotificationService::class)->notifyRoles(
            branchId: $approved->branch_id,
            roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
            title: "Payment Approved — Ready to Mark Paid: {$approved->payment_no}",
            body: "Supplier Payment {$approved->payment_no} (ETB {$approved->amount_paid}) has been approved and is ready to be marked paid.",
            actionLabel: 'Open Supplier Payments',
            actionUrl: url('/admin/supplier-payments'),
            excludeUserId: $approver->id,
            color: 'success',
        );

        return $approved;
    }

    public function markPaid(SupplierPayment $payment, User $user): SupplierPayment
    {
        if ($payment->status !== SupplierPayment::STATUS_APPROVED) {
            throw new DomainException("Only approved supplier payments can be marked paid (current status: {$payment->status}).");
        }

        if (! $this->access->can($user, 'purchasing.bottler_invoices.post', $payment->branch_id)
            && ! $this->access->can($user, 'purchasing.bottler_invoices.approve', $payment->branch_id)) {
            throw new AuthorizationException('You do not have permission to post supplier payments.');
        }

        return DB::transaction(function () use ($payment, $user): SupplierPayment {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $payment->forceFill([
                'status' => SupplierPayment::STATUS_PAID,
                'paid_at' => $now,
            ])->save();

            /** @var SupplierInvoice $invoice */
            $invoice = $payment->invoice()->withoutGlobalScopes()->firstOrFail();
            $invoice->forceFill(['status' => SupplierInvoice::STATUS_PAID])->save();

            // Append payment debit to append-only supplier_ledger
            if (Rounding::money($payment->amount_paid)->isPositive()) {
                SupplierLedgerEntry::withoutGlobalScopes()->create([
                    'branch_id' => $payment->branch_id,
                    'supplier_id' => $payment->supplier_id,
                    'entry_type' => SupplierLedgerEntry::TYPE_PAYMENT,
                    'entry_date' => $now->toDateString(),
                    'debit' => $payment->amount_paid,
                    'credit' => '0.00',
                    'reference_type' => $payment->getMorphClass(),
                    'reference_id' => $payment->id,
                    'reference_no' => $payment->payment_no,
                    'user_id' => $user->id,
                    'notes' => "Payment ({$payment->method}) for {$invoice->supplier_invoice_no}",
                ]);

                // Automatically record outgoing bank transfer in Bank Statement as a Debit
                if ($payment->method === SupplierPayment::METHOD_BANK && $payment->bank_account_id !== null) {
                    $reference = ($payment->transaction_ref !== null && $payment->transaction_ref !== '')
                        ? $payment->transaction_ref
                        : $payment->payment_no;

                    $exists = DB::table('bank_statement_lines')
                        ->where('branch_id', $payment->branch_id)
                        ->where('bank_account_id', $payment->bank_account_id)
                        ->where('reference', $reference)
                        ->exists();

                    if (! $exists) {
                        $supplierName = (string) (DB::table('suppliers')->where('id', $payment->supplier_id)->value('name') ?? 'Supplier');
                        $paidAmt = Rounding::money($payment->amount_paid);

                        DB::table('bank_statement_lines')->insert([
                            'branch_id' => $payment->branch_id,
                            'bank_account_id' => $payment->bank_account_id,
                            'sender_name' => $supplierName,
                            'statement_date' => $now->toDateString(),
                            'reference' => $reference,
                            'description' => "Supplier Payment {$payment->payment_no} (Invoice {$invoice->supplier_invoice_no})",
                            'amount' => (string) $paidAmt->negated(),
                            'credit' => '0.00',
                            'debit' => (string) $paidAmt,
                            'status' => 'matched',
                            'matched_at' => $now,
                            'matched_by' => $user->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            // Append withholding debit to append-only supplier_ledger
            if (Rounding::money($payment->withholding_amount)->isPositive()) {
                SupplierLedgerEntry::withoutGlobalScopes()->create([
                    'branch_id' => $payment->branch_id,
                    'supplier_id' => $payment->supplier_id,
                    'entry_type' => SupplierLedgerEntry::TYPE_WITHHOLDING,
                    'entry_date' => $now->toDateString(),
                    'debit' => $payment->withholding_amount,
                    'credit' => '0.00',
                    'reference_type' => $payment->getMorphClass(),
                    'reference_id' => $payment->id,
                    'reference_no' => $invoice->withholding_invoice_no ?? $payment->payment_no,
                    'user_id' => $user->id,
                    'notes' => "3% WHT for {$invoice->supplier_invoice_no}",
                ]);
            }

            SupplierPaymentPaid::dispatch(
                $payment->branch_id,
                $user->id,
                $payment->id,
                $payment->payment_no,
                $payment->supplier_invoice_id,
                $payment->amount_paid,
                $payment->withholding_amount,
            );

            return $payment->refresh();
        });
    }

    public function reconcileMonth(
        int $branchId,
        int $supplierId,
        string $yearMonth,
        string $statementOpening = '0.00',
        string $statementInvoices = '0.00',
        string $statementCredits = '0.00',
        string $statementPayments = '0.00',
        string $statementClosing = '0.00',
    ): array {
        $start = CarbonImmutable::parse("{$yearMonth}-01", 'Africa/Addis_Ababa')->startOfMonth();
        $end = $start->endOfMonth();

        // Opening balance before $start = SUM(credit - debit)
        $priorRows = DB::table('supplier_ledger')
            ->where('branch_id', $branchId)
            ->where('supplier_id', $supplierId)
            ->whereDate('entry_date', '<', $start->toDateString())
            ->get(['debit', 'credit']);

        $opening = BigDecimal::of('0.00');
        foreach ($priorRows as $r) {
            $opening = $opening->plus(Rounding::money((string) $r->credit))->minus(Rounding::money((string) $r->debit));
        }

        $periodRows = DB::table('supplier_ledger')
            ->where('branch_id', $branchId)
            ->where('supplier_id', $supplierId)
            ->whereDate('entry_date', '>=', $start->toDateString())
            ->whereDate('entry_date', '<=', $end->toDateString())
            ->get(['entry_type', 'debit', 'credit']);

        $invoices = BigDecimal::of('0.00');
        $credits = BigDecimal::of('0.00');
        $payments = BigDecimal::of('0.00');
        $withholding = BigDecimal::of('0.00');

        foreach ($periodRows as $r) {
            match ((string) $r->entry_type) {
                SupplierLedgerEntry::TYPE_INVOICE => $invoices = $invoices->plus(Rounding::money((string) $r->credit)),
                SupplierLedgerEntry::TYPE_CREDIT_NOTE => $credits = $credits->plus(Rounding::money((string) $r->debit)),
                SupplierLedgerEntry::TYPE_PAYMENT => $payments = $payments->plus(Rounding::money((string) $r->debit)),
                SupplierLedgerEntry::TYPE_WITHHOLDING => $withholding = $withholding->plus(Rounding::money((string) $r->debit)),
                default => null,
            };
        }

        $closing = Rounding::money($opening->plus($invoices)->minus($credits)->minus($payments)->minus($withholding));
        $ledgerPaymentsAndWht = Rounding::money($payments->plus($withholding));

        $stmtOpening = Rounding::money($statementOpening);
        $stmtInvoices = Rounding::money($statementInvoices);
        $stmtCredits = Rounding::money($statementCredits);
        $stmtPayments = Rounding::money($statementPayments);
        $stmtClosing = Rounding::money($statementClosing);

        return [
            'year_month' => $yearMonth,
            'ledger' => [
                'opening' => (string) Rounding::money($opening),
                'invoices' => (string) Rounding::money($invoices),
                'credits' => (string) Rounding::money($credits),
                'payments' => (string) Rounding::money($payments),
                'withholding' => (string) Rounding::money($withholding),
                'payments_and_withholding' => (string) $ledgerPaymentsAndWht,
                'closing' => (string) $closing,
            ],
            'statement' => [
                'opening' => (string) $stmtOpening,
                'invoices' => (string) $stmtInvoices,
                'credits' => (string) $stmtCredits,
                'payments' => (string) $stmtPayments,
                'closing' => (string) $stmtClosing,
            ],
            'differences' => [
                'opening' => (string) Rounding::money($opening->minus($stmtOpening)),
                'invoices' => (string) Rounding::money($invoices->minus($stmtInvoices)),
                'credits' => (string) Rounding::money($credits->minus($stmtCredits)),
                'payments' => (string) Rounding::money($ledgerPaymentsAndWht->minus($stmtPayments)),
                'closing' => (string) Rounding::money($closing->minus($stmtClosing)),
            ],
        ];
    }
}
