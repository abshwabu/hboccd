<?php

namespace App\Modules\Credit\Services;

use App\Models\User;
use App\Modules\Credit\Contracts\PrepaidLedgerServiceContract;
use App\Modules\Credit\Models\CustomerPrepaidEntry;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class PrepaidLedgerService implements PrepaidLedgerServiceContract
{
    public function balance(int $branchId, int $customerId): string
    {
        $latest = CustomerPrepaidEntry::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->orderByDesc('id')
            ->value('running_balance');

        return $latest !== null ? (string) Rounding::money((string) $latest) : '0.00';
    }

    public function deposit(
        int $branchId,
        int $customerId,
        string $amount,
        string $documentType,
        ?int $documentId,
        ?string $documentNo,
        User $actor,
        ?string $notes = null,
    ): CustomerPrepaidEntry {
        $amt = Rounding::money($amount);
        if ($amt->compareTo(BigDecimal::zero()) <= 0) {
            throw new DomainException('Prepaid deposit amount must be greater than zero.');
        }

        return DB::transaction(function () use ($branchId, $customerId, $amt, $documentType, $documentId, $documentNo, $actor, $notes): CustomerPrepaidEntry {
            $current = $this->lockedCurrentBalance($branchId, $customerId);
            $nextBalance = Rounding::money($current->plus($amt));

            /** @var CustomerPrepaidEntry $entry */
            $entry = CustomerPrepaidEntry::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'amount' => (string) $amt,
                'running_balance' => (string) $nextBalance,
                'document_type' => $documentType,
                'document_id' => $documentId,
                'document_no' => $documentNo,
                'notes' => $notes,
                'created_by' => $actor->id,
                'created_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ]);

            return $entry;
        });
    }

    public function draw(
        int $branchId,
        int $customerId,
        string $amount,
        string $documentType,
        ?int $documentId,
        ?string $documentNo,
        User $actor,
        ?string $notes = null,
    ): CustomerPrepaidEntry {
        $amt = Rounding::money($amount);
        if ($amt->compareTo(BigDecimal::zero()) <= 0) {
            throw new DomainException('Prepaid draw amount must be greater than zero.');
        }

        return DB::transaction(function () use ($branchId, $customerId, $amt, $documentType, $documentId, $documentNo, $actor, $notes): CustomerPrepaidEntry {
            $current = $this->lockedCurrentBalance($branchId, $customerId);

            if ($current->isLessThan($amt)) {
                throw new DomainException("Insufficient prepaid balance: available {$current} ETB, requested {$amt} ETB.");
            }

            $nextBalance = Rounding::money($current->minus($amt));

            /** @var CustomerPrepaidEntry $entry */
            $entry = CustomerPrepaidEntry::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'amount' => (string) $amt->negated(),
                'running_balance' => (string) $nextBalance,
                'document_type' => $documentType,
                'document_id' => $documentId,
                'document_no' => $documentNo,
                'notes' => $notes,
                'created_by' => $actor->id,
                'created_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ]);

            return $entry;
        });
    }

    private function lockedCurrentBalance(int $branchId, int $customerId): BigDecimal
    {
        $latest = DB::table('customer_prepaid_entries')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('running_balance');

        return $latest !== null ? Rounding::money((string) $latest) : BigDecimal::of('0.00');
    }
}
