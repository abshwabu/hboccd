<?php

namespace App\Modules\Credit\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Models\CreditException;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class CreditControlService implements CreditControlServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly AuditLoggerContract $audit,
    ) {}

    public function requestException(
        int $branchId,
        int $customerId,
        ?int $invoiceId,
        string $reason,
        CarbonInterface $expiresAt,
        User $requester,
        bool $singleUse = true,
    ): CreditException {
        if (trim($reason) === '') {
            throw new DomainException('A reason is required when requesting a credit exception.');
        }

        /** @var CreditException $exception */
        $exception = CreditException::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'customer_id' => $customerId,
            'invoice_id' => $invoiceId,
            'requested_by' => $requester->id,
            'reason' => trim($reason),
            'expires_at' => CarbonImmutable::instance($expiresAt),
            'single_use' => $singleUse,
            'status' => CreditException::STATUS_PENDING,
        ]);

        return $exception;
    }

    public function approveException(CreditException $exception, User $approver): CreditException
    {
        if (! $this->access->can($approver, 'credit.accounts.approve', $exception->branch_id)
            && ! $this->access->can($approver, 'sales.orders.approve', $exception->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve credit exceptions.');
        }

        if ($exception->requested_by === $approver->id) {
            throw new DomainException('Separation of duties violation: the user who requested a credit exception cannot approve it.');
        }

        if ($exception->status !== CreditException::STATUS_PENDING) {
            throw new DomainException("Only pending credit exceptions can be approved (current status: {$exception->status}).");
        }

        return DB::transaction(function () use ($exception, $approver): CreditException {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $exception->forceFill([
                'approved_by' => $approver->id,
                'approved_at' => $now,
                'status' => CreditException::STATUS_APPROVED,
            ])->save();

            // Unblock customer on approved exception
            DB::table('customers')
                ->where('id', $exception->customer_id)
                ->update(['credit_blocked_at' => null, 'updated_at' => $now]);

            return $exception->refresh();
        });
    }

    public function evaluateBranch(?int $branchId = null, ?CarbonInterface $asOf = null): array
    {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $query = DB::table('customers')
            ->where('type', 'account')
            ->where('status', 'active')
            ->whereNull('archived_at');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $customers = $query->get(['id', 'branch_id', 'terms_days', 'credit_blocked_at']);

        $blocked = 0;
        $unblocked = 0;

        foreach ($customers as $customer) {
            $customerId = (int) $customer->id;
            $cBranchId = (int) $customer->branch_id;
            $termsDays = max(0, (int) $customer->terms_days);

            $overdueCount = $this->countOverdueInvoices($cBranchId, $customerId, $termsDays, $now);
            $hasActiveException = $this->hasActiveApprovedException($cBranchId, $customerId, $now);

            if ($overdueCount > 0 && ! $hasActiveException) {
                if ($customer->credit_blocked_at === null) {
                    DB::table('customers')
                        ->where('id', $customerId)
                        ->update(['credit_blocked_at' => $now, 'updated_at' => $now]);
                    $blocked++;
                }
            } elseif ($customer->credit_blocked_at !== null) {
                DB::table('customers')
                    ->where('id', $customerId)
                    ->update(['credit_blocked_at' => null, 'updated_at' => $now]);
                $unblocked++;
            }
        }

        return ['blocked' => $blocked, 'unblocked' => $unblocked];
    }

    public function unblockOnPayment(int $branchId, int $customerId, ?CarbonInterface $asOf = null): bool
    {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $customer = DB::table('customers')->where('id', $customerId)->first(['id', 'terms_days', 'credit_blocked_at']);
        if ($customer === null || $customer->credit_blocked_at === null) {
            return false;
        }

        $overdueCount = $this->countOverdueInvoices($branchId, $customerId, max(0, (int) $customer->terms_days), $now);
        if ($overdueCount > 0) {
            return false;
        }

        DB::table('customers')
            ->where('id', $customerId)
            ->update(['credit_blocked_at' => null, 'updated_at' => $now]);

        return true;
    }

    public function accountsDueForReview(int $branchId, ?CarbonInterface $asOf = null): array
    {
        $today = ($asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa'))->toDateString();

        $rows = DB::table('customers')
            ->where('branch_id', $branchId)
            ->where('type', 'account')
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->where(function ($q) use ($today): void {
                $q->whereNull('next_review_date')
                    ->orWhere('next_review_date', '<=', $today);
            })
            ->orderBy('next_review_date')
            ->get(['id', 'code', 'name', 'credit_limit', 'terms_days', 'next_review_date', 'credit_blocked_at']);

        return $rows->map(static fn (object $r): array => [
            'customer_id' => (int) $r->id,
            'code' => (string) $r->code,
            'name' => (string) $r->name,
            'credit_limit' => (string) BigDecimal::of((string) $r->credit_limit)->toScale(2),
            'terms_days' => (int) $r->terms_days,
            'next_review_date' => $r->next_review_date !== null ? (string) $r->next_review_date : null,
            'credit_blocked_at' => $r->credit_blocked_at !== null ? (string) $r->credit_blocked_at : null,
        ])->values()->all();
    }

    public function completeAccountReview(
        int $branchId,
        int $customerId,
        CarbonInterface $nextReviewDate,
        User $reviewer,
        ?string $notes = null,
    ): void {
        if (! $this->access->can($reviewer, 'credit.accounts.edit', $branchId)
            && ! $this->access->can($reviewer, 'credit.accounts.approve', $branchId)
            && ! $this->access->can($reviewer, 'parties.customers.approve', $branchId)) {
            throw new AuthorizationException('You do not have permission to complete customer account reviews.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        DB::table('customers')
            ->where('id', $customerId)
            ->where('branch_id', $branchId)
            ->update([
                'last_reviewed_at' => $now,
                'next_review_date' => CarbonImmutable::instance($nextReviewDate)->toDateString(),
                'updated_at' => $now,
            ]);

        $this->audit->record(
            action: 'account_reviewed',
            auditable: $reviewer,
            oldValues: null,
            newValues: [
                'customer_id' => $customerId,
                'last_reviewed_at' => $now->toIso8601String(),
                'next_review_date' => CarbonImmutable::instance($nextReviewDate)->toDateString(),
                'notes' => $notes,
            ],
            actor: $reviewer,
            meta: ['branch_id' => $branchId],
        );
    }

    public function countOverdueInvoices(int $branchId, int $customerId, int $termsDays, CarbonImmutable $asOf): int
    {
        $invoices = DB::table('sales_invoices')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', 'posted')
            ->get(['id', 'net_due', 'posted_at', 'created_at']);

        $overdue = 0;

        foreach ($invoices as $inv) {
            $directPaid = DB::table('payments')
                ->where('invoice_id', $inv->id)
                ->whereIn('status', ['confirmed', 'posted'])
                ->sum('amount');

            $allocPaid = DB::table('payment_allocations')
                ->where('invoice_id', $inv->id)
                ->sum('amount');

            $paid = BigDecimal::of((string) ($directPaid ?: '0'))->plus(BigDecimal::of((string) ($allocPaid ?: '0')));
            $outstanding = BigDecimal::of((string) $inv->net_due)->minus($paid);
            if ($outstanding->compareTo(BigDecimal::zero()) <= 0) {
                continue;
            }

            $baseDate = CarbonImmutable::parse((string) ($inv->posted_at ?? $inv->created_at));
            $dueDate = $baseDate->addDays($termsDays);

            if ($asOf->greaterThan($dueDate)) {
                $overdue++;
            }
        }

        return $overdue;
    }

    public function hasActiveApprovedException(int $branchId, int $customerId, CarbonImmutable $asOf): bool
    {
        return CreditException::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', CreditException::STATUS_APPROVED)
            ->whereNull('consumed_at')
            ->where('expires_at', '>=', $asOf)
            ->exists();
    }
}
