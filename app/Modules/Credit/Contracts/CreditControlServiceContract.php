<?php

namespace App\Modules\Credit\Contracts;

use App\Models\User;
use App\Modules\Credit\Models\CreditException;
use Carbon\CarbonInterface;

interface CreditControlServiceContract
{
    public function requestException(
        int $branchId,
        int $customerId,
        ?int $invoiceId,
        string $reason,
        CarbonInterface $expiresAt,
        User $requester,
        bool $singleUse = true,
    ): CreditException;

    public function approveException(CreditException $exception, User $approver): CreditException;

    /**
     * Evaluate all active account customers (optionally for one branch) and set/clear credit_blocked_at.
     *
     * @return array{blocked: int, unblocked: int}
     */
    public function evaluateBranch(?int $branchId = null, ?CarbonInterface $asOf = null): array;

    /**
     * Unblock a customer if they no longer have any overdue unpaid invoices.
     */
    public function unblockOnPayment(int $branchId, int $customerId, ?CarbonInterface $asOf = null): bool;

    /**
     * Return active account customers whose next_review_date is due (<= asOf or unset).
     *
     * @return list<array{
     *     customer_id: int,
     *     code: string,
     *     name: string,
     *     credit_limit: string,
     *     terms_days: int,
     *     next_review_date: ?string,
     *     credit_blocked_at: ?string,
     * }>
     */
    public function accountsDueForReview(int $branchId, ?CarbonInterface $asOf = null): array;

    public function completeAccountReview(
        int $branchId,
        int $customerId,
        CarbonInterface $nextReviewDate,
        User $reviewer,
        ?string $notes = null,
    ): void;
}
