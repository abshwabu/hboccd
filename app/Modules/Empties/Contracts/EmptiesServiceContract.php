<?php

namespace App\Modules\Empties\Contracts;

use App\Models\User;
use App\Modules\Empties\DTOs\EmptiesPartyBalanceDTO;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

interface EmptiesServiceContract
{
    /**
     * Issue returnables with a sale.
     * - Increases an account customer's empties balance by returnable cases sent out and records deposit value.
     * - Walk-ins create NO balance (still returns exact deposit ETB to charge on the invoice).
     * - PET products produce 0.00 deposit and zero ledger rows.
     *
     * @param  list<array{product_id: int, qty_cases: int}>  $productLines
     */
    public function issueWithSale(
        int $branchId,
        ?int $customerId,
        array $productLines,
        Model $document,
        ?string $documentNo = null,
        ?User $user = null,
    ): string;

    /**
     * Credit good empties returned by a customer or walk-in.
     * Returns exact credit value in ETB, increases depot empties stock, and reduces an account customer's balance.
     *
     * @param  list<array{product_id?: int|null, returnable_item_id?: int|null, qty_good: int}>  $countedLines
     */
    public function creditReturn(
        int $branchId,
        ?int $customerId,
        array $countedLines,
        Model $document,
        ?string $documentNo = null,
        ?User $user = null,
    ): string;

    /**
     * Return a customer's empties balance in components, cases, and ETB at current deposit.
     */
    public function balance(
        int $branchId,
        int $customerId,
        ?CarbonInterface $asOf = null,
    ): EmptiesPartyBalanceDTO;

    /**
     * Settle an account customer's empties balance in cash at the current deposit with manager approval & audit entry.
     *
     * @param  string  $direction  'charge_customer' (customer pays cash to clear owed empties) | 'payout_customer' (depot pays cash for customer credit)
     * @return array{
     *     settlement_etb: string,
     *     cases_settled: int,
     *     direction: string,
     *     balance_after: EmptiesPartyBalanceDTO,
     * }
     */
    public function settleInCash(
        int $branchId,
        int $customerId,
        int $emptyCaseProductId,
        int $casesToSettle,
        string $direction,
        User $approver,
        ?string $notes = null,
    ): array;

    /**
     * Expose depot empties area lines (bottles, crates, pallets) with current good system qty
     * and deposit for Module 07 monthly full counts.
     *
     * @return list<array{
     *     returnable_item_id: int,
     *     code: string,
     *     name: string,
     *     type: string,
     *     system_qty: int,
     *     deposit_etb: string,
     * }>
     */
    public function depotCountLines(int $branchId): array;

    /**
     * Post a depot empties count adjustment (from Module 07 monthly full count) through EmptiesService.
     */
    public function adjustFromCount(
        int $branchId,
        int $returnableItemId,
        int $qtyDelta,
        Model $document,
        ?string $documentNo = null,
        ?User $user = null,
        ?string $notes = null,
    ): void;
}
