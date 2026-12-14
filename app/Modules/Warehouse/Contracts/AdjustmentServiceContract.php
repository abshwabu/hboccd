<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\AdjustmentRequest;

interface AdjustmentServiceContract
{
    /**
     * Create and submit an adjustment request, valuing lines from Module 02 landed cost.
     *
     * @param  array{
     *     branch_id: int,
     *     count_session_id?: int|null,
     *     reason: string,
     *     independent_recount_ref?: string|null,
     *     explanation?: string|null,
     *     corrective_action?: string|null,
     * }  $header
     * @param  list<array{
     *     product_id?: int|null,
     *     returnable_item_id?: int|null,
     *     batch_id?: int|null,
     *     location_id?: int|null,
     *     qty_delta_units: int,
     * }>  $lines
     */
    public function createAndRequest(array $header, array $lines, User $requester): AdjustmentRequest;

    /**
     * Approve an adjustment request (Warehouse/Operations Manager; plus GM when total_value > adjustment_gm_limit).
     */
    public function approve(AdjustmentRequest $request, User $approver): AdjustmentRequest;

    /**
     * Reject an adjustment request with a reason.
     */
    public function reject(AdjustmentRequest $request, string $reason, User $approver): AdjustmentRequest;

    /**
     * Post an approved adjustment request into StockService (requester, approver, poster must be 3 distinct users;
     * counter on linked count_session cannot post). Dispatches StockAdjustmentPosted after commit.
     */
    public function post(AdjustmentRequest $request, User $poster): AdjustmentRequest;
}
