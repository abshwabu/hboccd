<?php

namespace App\Modules\Credit\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Contracts\CustomerReturnServiceContract;
use App\Modules\Credit\Contracts\PrepaidLedgerServiceContract;
use App\Modules\Credit\Models\CustomerReturn;
use App\Modules\Warehouse\Contracts\QuarantineAndRecallServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class CustomerReturnService implements CustomerReturnServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly StockServiceContract $stock,
        private readonly QuarantineAndRecallServiceContract $quarantine,
        private readonly PrepaidLedgerServiceContract $prepaid,
        private readonly CreditControlServiceContract $creditControl,
    ) {}

    public function requestReturn(
        int $branchId,
        int $customerId,
        int $invoiceId,
        string $reason,
        array $evidenceAttachments,
        array $lines,
        User $creator,
        ?CarbonInterface $reportedAt = null,
        ?string $notes = null,
    ): CustomerReturn {
        if (! in_array($reason, CustomerReturn::REASONS, true)) {
            throw new DomainException("Invalid customer return reason [{$reason}].");
        }

        if ($evidenceAttachments === []) {
            throw new DomainException('Customer returns require at least one evidence attachment.');
        }

        if ($lines === []) {
            throw new DomainException('Customer return must contain at least one product line.');
        }

        $invoice = DB::table('sales_invoices')
            ->where('id', $invoiceId)
            ->where('branch_id', $branchId)
            ->first(['id', 'customer_id', 'posted_at', 'created_at']);

        if ($invoice === null) {
            throw new DomainException("Invoice #{$invoiceId} not found in branch #{$branchId}.");
        }

        $reported = $reportedAt !== null
            ? CarbonImmutable::instance($reportedAt)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $invoiceTime = CarbonImmutable::parse((string) ($invoice->posted_at ?? $invoice->created_at));
        $windowHoursRaw = $this->settings->get('returns_window_hours', $branchId);
        $windowHours = is_numeric($windowHoursRaw) ? (int) $windowHoursRaw : 48;

        $elapsedHours = $invoiceTime->diffInHours($reported, false);
        if ($elapsedHours > $windowHours) {
            throw new DomainException("Customer return window expired ({$elapsedHours}h > {$windowHours}h limit).");
        }

        $creditTotal = BigDecimal::of('0.00');
        foreach ($lines as $line) {
            $creditTotal = $creditTotal->plus(Rounding::money($line['line_credit_etb']));
        }

        return DB::transaction(function () use ($branchId, $customerId, $invoiceId, $reported, $reason, $evidenceAttachments, $lines, $creditTotal, $creator, $notes): CustomerReturn {
            $returnNo = $this->numbers->next('customer_return', $branchId);

            /** @var CustomerReturn $ret */
            $ret = CustomerReturn::withoutGlobalScopes()->create([
                'return_no' => $returnNo,
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'invoice_id' => $invoiceId,
                'reported_at' => $reported,
                'reason' => $reason,
                'evidence_attachments' => $evidenceAttachments,
                'lines' => $lines,
                'credit_amount' => (string) Rounding::money($creditTotal),
                'status' => CustomerReturn::STATUS_REQUESTED,
                'created_by' => $creator->id,
                'notes' => $notes,
            ]);

            return $ret;
        });
    }

    public function approveReturn(CustomerReturn $return, User $supervisor): CustomerReturn
    {
        if (! $this->access->can($supervisor, 'credit.accounts.approve', $return->branch_id)
            && ! $this->access->can($supervisor, 'sales.orders.approve', $return->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve customer returns.');
        }

        if ($return->created_by === $supervisor->id) {
            throw new DomainException('Separation of duties violation: the creator of a customer return cannot approve it.');
        }

        if ($return->status !== CustomerReturn::STATUS_REQUESTED) {
            throw new DomainException("Only requested returns can be approved (current status: {$return->status}).");
        }

        $return->forceFill([
            'supervisor_id' => $supervisor->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'status' => CustomerReturn::STATUS_APPROVED,
        ])->save();

        return $return->refresh();
    }

    public function rejectReturn(CustomerReturn $return, User $supervisor, string $reason): CustomerReturn
    {
        if ($return->created_by === $supervisor->id) {
            throw new DomainException('Separation of duties violation: the creator of a customer return cannot reject it.');
        }

        $return->forceFill([
            'supervisor_id' => $supervisor->id,
            'status' => CustomerReturn::STATUS_REJECTED,
            'notes' => trim(($return->notes ? $return->notes."\n" : '')."Rejected: {$reason}"),
        ])->save();

        return $return->refresh();
    }

    public function receiveIntoQuarantine(
        CustomerReturn $return,
        int $returnsZoneLocationId,
        User $storekeeper,
    ): CustomerReturn {
        if ($return->status !== CustomerReturn::STATUS_APPROVED) {
            throw new DomainException("Customer return {$return->return_no} must be approved before receiving into quarantine.");
        }

        return DB::transaction(function () use ($return, $returnsZoneLocationId, $storekeeper): CustomerReturn {
            $caseIds = [];

            foreach ($return->lines as $line) {
                $productId = (int) $line['product_id'];
                $batchId = (int) $line['batch_id'];
                $qtyUnits = max(1, (int) $line['qty_units']);

                // Receive returned goods into the returns zone, then open a Module 07 quarantine case
                $this->stock->receive(
                    productId: $productId,
                    batchId: $batchId,
                    locationId: $returnsZoneLocationId,
                    qty: $qtyUnits,
                    status: StockStatus::AVAILABLE,
                    document: StockDocumentRef::fromModel($return, $return->return_no, $storekeeper),
                );

                $case = $this->quarantine->openQuarantineCase(
                    branchId: $return->branch_id,
                    source: 'customer_return',
                    productId: $productId,
                    batchId: $batchId,
                    qtyUnits: $qtyUnits,
                    locationId: $returnsZoneLocationId,
                    notes: "Customer return {$return->return_no} ({$return->reason})",
                    user: $storekeeper,
                );

                $caseIds[] = $case->id;
            }

            $return->forceFill([
                'quarantine_case_ids' => $caseIds,
                'status' => CustomerReturn::STATUS_RECEIVED,
            ])->save();

            return $return->refresh();
        });
    }

    public function recordQualityDecision(
        CustomerReturn $return,
        string $decision,
        User $qualityOfficer,
        ?string $notes = null,
    ): CustomerReturn {
        if ($return->status !== CustomerReturn::STATUS_RECEIVED) {
            throw new DomainException("Customer return {$return->return_no} must be received into quarantine before quality decision.");
        }

        if (! in_array($decision, ['restock', 'claim', 'destroy'], true)) {
            throw new DomainException("Invalid quality decision [{$decision}]. Use restock, claim, or destroy.");
        }

        $return->forceFill([
            'decision' => $decision,
            'decided_by' => $qualityOfficer->id,
            'decided_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'status' => CustomerReturn::STATUS_DECIDED,
            'notes' => $notes !== null ? trim(($return->notes ? $return->notes."\n" : '').$notes) : $return->notes,
        ])->save();

        return $return->refresh();
    }

    public function issueCreditNote(
        CustomerReturn $return,
        User $financeUser,
        string $target = 'invoice_balance',
    ): CustomerReturn {
        if ($return->status !== CustomerReturn::STATUS_DECIDED) {
            throw new DomainException("Credit note cannot be issued before Quality & Safety Officer decision (current status: {$return->status}).");
        }

        if (! in_array($target, ['invoice_balance', 'prepaid'], true)) {
            throw new DomainException("Invalid credit target [{$target}]. Use invoice_balance or prepaid.");
        }

        return DB::transaction(function () use ($return, $financeUser, $target): CustomerReturn {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $creditNoteNo = $this->numbers->next('credit_note', $return->branch_id);

            if ($target === 'prepaid') {
                $this->prepaid->deposit(
                    branchId: $return->branch_id,
                    customerId: $return->customer_id,
                    amount: $return->credit_amount,
                    documentType: 'customer_return_credit_note',
                    documentId: $return->id,
                    documentNo: $creditNoteNo,
                    actor: $financeUser,
                    notes: "Credit note {$creditNoteNo} for return {$return->return_no}",
                );
            } else {
                $paymentId = (int) DB::table('payments')->insertGetId([
                    'payment_no' => $creditNoteNo,
                    'branch_id' => $return->branch_id,
                    'customer_id' => $return->customer_id,
                    'invoice_id' => null,
                    'method' => 'credit',
                    'amount' => $return->credit_amount,
                    'status' => 'confirmed',
                    'received_by' => $financeUser->id,
                    'confirmed_by' => $financeUser->id,
                    'confirmed_at' => $now,
                    'notes' => "Customer return credit note {$creditNoteNo} ({$return->return_no})",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('payment_allocations')->insert([
                    'branch_id' => $return->branch_id,
                    'payment_id' => $paymentId,
                    'invoice_id' => $return->invoice_id,
                    'amount' => $return->credit_amount,
                    'allocated_at' => $now,
                    'allocation_reason' => "Customer return {$return->return_no}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->creditControl->unblockOnPayment($return->branch_id, $return->customer_id, $now);
            }

            $return->forceFill([
                'credit_note_no' => $creditNoteNo,
                'credited_at' => $now,
                'credit_target' => $target,
                'status' => CustomerReturn::STATUS_CREDITED,
            ])->save();

            return $return->refresh();
        });
    }
}
