<?php

namespace App\Modules\Van\Contracts;

use App\Models\User;
use App\Modules\Van\Models\CreditSaleDeclaration;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripSettlement;

interface VanSettlementServiceContract
{
    /**
     * Record physical return counts of full goods and empties at the end of a trip.
     *
     * @param  list<array{product_id: int, counted_units: int}>  $fullGoodsCounts
     * @param  list<array{returnable_item_id: int, counted_qty: int, condition: string}>  $emptiesCounts
     */
    public function recordReturnCounts(
        Trip $trip,
        array $fullGoodsCounts,
        array $emptiesCounts,
        User $storekeeper,
    ): Trip;

    /**
     * Cashier enters a declared credit sale from the salesman's paper invoice.
     * Creates a posted van_credit invoice via Module 09 contract and updates customer empties via Module 08.
     *
     * @param  array{
     *     customer_id: int,
     *     lines: list<array{product_id: int, qty_cases: int}>,
     *     empties_returned_by_customer?: list<array{product_id?: int|null, returnable_item_id?: int|null, qty_good: int}>,
     *     supporting_invoice_no?: string|null,
     * }  $data
     */
    public function declareCreditSale(Trip $trip, array $data, User $cashier): CreditSaleDeclaration;

    /**
     * Compute the full expected settlement snapshot (Decision D13) without mutating state.
     *
     * @return array<string, mixed>
     */
    public function calculateExpected(Trip $trip, string $collectionsOfOldDebts = '0.00'): array;

    /**
     * Settle and sign off a counted trip with salesman, storekeeper, cashier (and supervisor if variance > tolerance).
     * Enforces SoD Rule 8, handles shortage_recoveries & surplus investigations, and dispatches TripSettled.
     *
     * @param  array{
     *     counted_cash: string,
     *     counted_bank: string,
     *     collections_of_old_debts?: string,
     *     notes?: string|null,
     * }  $settlementData
     */
    public function settleAndSign(
        Trip $trip,
        array $settlementData,
        User $salesman,
        User $storekeeper,
        User $cashier,
        ?User $supervisor = null,
    ): TripSettlement;
}
