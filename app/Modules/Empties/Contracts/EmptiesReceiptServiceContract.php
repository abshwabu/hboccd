<?php

namespace App\Modules\Empties\Contracts;

use App\Models\User;
use App\Modules\Empties\Models\EmptiesReceipt;

interface EmptiesReceiptServiceContract
{
    /**
     * Create a draft empties receipt recording the source count and balance_before snapshot.
     *
     * @param  array{
     *     branch_id: int,
     *     party_type: string,
     *     party_id?: int|null,
     *     reference_type: string,
     *     reference_id?: int|null,
     *     route_id?: int|null,
     *     vehicle_plate?: string|null,
     *     received_at?: string|null,
     *     notes?: string|null,
     * }  $header
     * @param  list<array{
     *     returnable_item_id?: int|null,
     *     empty_case_product_id?: int|null,
     *     qty_counted_at_source: int,
     *     notes?: string|null,
     * }>  $lines
     */
    public function createDraft(array $header, array $lines, User $clerk): EmptiesReceipt;

    /**
     * Record warehouse recount and sort split (good, damaged, foreign, broken).
     * Broken and foreign are rejected (0 credit); damaged follows damaged_empties_credit_mode.
     *
     * @param  list<array{
     *     line_id: int,
     *     qty_recounted_at_warehouse: int,
     *     qty_good: int,
     *     qty_damaged?: int,
     *     qty_foreign?: int,
     *     qty_broken?: int,
     *     notes?: string|null,
     * }>  $lines
     */
    public function recordWarehouseRecountAndSort(
        EmptiesReceipt $receipt,
        array $lines,
        User $clerk,
        ?string $damagedCreditRate = null,
    ): EmptiesReceipt;

    /**
     * Post a sorted empties receipt to empties_ledger & empties_stock and snapshot balance_after.
     * Requires sort completion; for reference_type = to_bottler requires joint signatures in document_signoffs.
     */
    public function post(EmptiesReceipt $receipt, User $poster): EmptiesReceipt;
}
