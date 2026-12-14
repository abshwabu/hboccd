<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Purchasing\Events\ClaimCreated;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\CreditNote;
use App\Modules\Purchasing\Models\SupplierLedgerEntry;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ClaimService implements ClaimServiceContract
{
    public const int DEFAULT_CLAIM_PERIOD_DAYS = 7;

    public function __construct(
        private readonly SettingsContract $settings,
        private readonly AccessServiceContract $access,
    ) {}

    /**
     * @param  list<string>  $batchCodes
     */
    public function createFromDiscrepancy(
        int $branchId,
        int $supplierId,
        string $claimType,
        string $amount,
        CarbonInterface|string $deliveryDate,
        ?int $grnId = null,
        ?int $poId = null,
        ?int $supplierInvoiceId = null,
        ?int $productId = null,
        int $qtyCases = 0,
        array $batchCodes = [],
        ?User $user = null,
        ?string $notes = null,
    ): Claim {
        if (! in_array($claimType, Claim::TYPES, true)) {
            throw new InvalidArgumentException("Invalid claim type [{$claimType}].");
        }

        $roundedAmount = Rounding::money($amount);
        if ($roundedAmount->isNegative()) {
            throw new InvalidArgumentException('Claim amount cannot be negative.');
        }

        $delivery = $deliveryDate instanceof CarbonInterface
            ? CarbonImmutable::instance($deliveryDate)->startOfDay()
            : CarbonImmutable::parse($deliveryDate, 'Africa/Addis_Ababa')->startOfDay();

        $periodDays = $this->resolveClaimPeriodDays($branchId);
        $deadline = $delivery->addDays($periodDays);

        return DB::transaction(function () use (
            $branchId,
            $supplierId,
            $claimType,
            $roundedAmount,
            $delivery,
            $deadline,
            $grnId,
            $poId,
            $supplierInvoiceId,
            $productId,
            $qtyCases,
            $batchCodes,
            $user,
            $notes,
        ): Claim {
            $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
            $nextSeq = Claim::withoutGlobalScopes()->where('branch_id', $branchId)->count() + 1;
            $claimNo = sprintf('%s-CLM-%06d', $branchCode, $nextSeq);

            /** @var Claim $claim */
            $claim = Claim::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'claim_no' => $claimNo,
                'supplier_id' => $supplierId,
                'po_id' => $poId,
                'supplier_invoice_id' => $supplierInvoiceId,
                'grn_id' => $grnId,
                'product_id' => $productId,
                'qty_cases' => max(0, $qtyCases),
                'claim_type' => $claimType,
                'batch_codes' => $batchCodes,
                'amount' => (string) $roundedAmount,
                'delivery_date' => $delivery->toDateString(),
                'deadline' => $deadline->toDateString(),
                'status' => Claim::STATUS_OPEN,
                'created_by' => $user?->id,
                'notes' => $notes,
            ]);

            ClaimCreated::dispatch(
                $claim->branch_id,
                $user?->id,
                $claim->id,
                $claim->claim_no,
                $claim->claim_type,
                $claim->amount,
            );

            return $claim;
        });
    }

    public function submit(Claim $claim, User $user): Claim
    {
        if ($claim->status !== Claim::STATUS_OPEN) {
            throw new DomainException("Only open claims can be submitted (current status: {$claim->status}).");
        }

        if (! $this->access->can($user, 'purchasing.bottler_invoices.edit', $claim->branch_id)
            && ! $this->access->can($user, 'purchasing.purchase_orders.edit', $claim->branch_id)) {
            throw new AuthorizationException('You do not have permission to submit supplier claims.');
        }

        $claim->forceFill(['status' => Claim::STATUS_SUBMITTED])->save();

        return $claim->refresh();
    }

    public function accept(Claim $claim, User $user): Claim
    {
        if (! in_array($claim->status, [Claim::STATUS_OPEN, Claim::STATUS_SUBMITTED], true)) {
            throw new DomainException("Cannot accept claim in status [{$claim->status}].");
        }

        if (! $this->access->can($user, 'purchasing.bottler_invoices.approve', $claim->branch_id)) {
            throw new AuthorizationException('You do not have permission to accept supplier claims.');
        }

        $claim->forceFill(['status' => Claim::STATUS_ACCEPTED])->save();

        return $claim->refresh();
    }

    public function reject(Claim $claim, User $user, string $reason): Claim
    {
        if (! in_array($claim->status, [Claim::STATUS_OPEN, Claim::STATUS_SUBMITTED], true)) {
            throw new DomainException("Cannot reject claim in status [{$claim->status}].");
        }

        if (! $this->access->can($user, 'purchasing.bottler_invoices.approve', $claim->branch_id)) {
            throw new AuthorizationException('You do not have permission to reject supplier claims.');
        }

        $claim->forceFill([
            'status' => Claim::STATUS_REJECTED,
            'notes' => trim(($claim->notes ? $claim->notes.' | ' : '').'Rejected: '.$reason),
        ])->save();

        return $claim->refresh();
    }

    public function recordCreditNote(
        int $branchId,
        int $supplierId,
        string $creditNoteNo,
        string $amount,
        CarbonInterface|string $creditDate,
        ?int $appliedToInvoiceId = null,
        ?int $claimId = null,
        ?User $user = null,
        ?string $notes = null,
    ): CreditNote {
        if ($user !== null && ! $this->access->can($user, 'purchasing.bottler_invoices.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to record supplier credit notes.');
        }

        $roundedAmount = Rounding::money($amount);
        if (! $roundedAmount->isPositive()) {
            throw new InvalidArgumentException('Credit note amount must be positive.');
        }

        $dateStr = $creditDate instanceof CarbonInterface
            ? CarbonImmutable::instance($creditDate)->toDateString()
            : CarbonImmutable::parse($creditDate, 'Africa/Addis_Ababa')->toDateString();

        return DB::transaction(function () use (
            $branchId,
            $supplierId,
            $creditNoteNo,
            $roundedAmount,
            $dateStr,
            $appliedToInvoiceId,
            $claimId,
            $user,
            $notes,
        ): CreditNote {
            /** @var CreditNote $cn */
            $cn = CreditNote::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'supplier_id' => $supplierId,
                'claim_id' => $claimId,
                'credit_note_no' => $creditNoteNo,
                'credit_date' => $dateStr,
                'amount' => (string) $roundedAmount,
                'applied_to_invoice_id' => $appliedToInvoiceId,
                'recorded_by' => $user?->id,
                'notes' => $notes,
            ]);

            if ($claimId !== null) {
                Claim::withoutGlobalScopes()
                    ->where('id', $claimId)
                    ->update(['status' => Claim::STATUS_CREDITED]);
            }

            SupplierLedgerEntry::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'supplier_id' => $supplierId,
                'entry_type' => SupplierLedgerEntry::TYPE_CREDIT_NOTE,
                'entry_date' => $dateStr,
                'debit' => (string) $roundedAmount,
                'credit' => '0.00',
                'reference_type' => $cn->getMorphClass(),
                'reference_id' => $cn->id,
                'reference_no' => $creditNoteNo,
                'user_id' => $user?->id,
                'notes' => "Supplier credit note {$creditNoteNo}",
            ]);

            return $cn;
        });
    }

    private function resolveClaimPeriodDays(int $branchId): int
    {
        try {
            $val = $this->settings->get('claim_period_days', $branchId);
            if (is_numeric($val) && (int) $val > 0) {
                return (int) $val;
            }
        } catch (InvalidArgumentException) {
            // Fall back to default
        }

        return self::DEFAULT_CLAIM_PERIOD_DAYS;
    }
}
