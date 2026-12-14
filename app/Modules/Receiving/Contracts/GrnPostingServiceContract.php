<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use App\Modules\Receiving\Models\GoodsReceipt;

interface GrnPostingServiceContract
{
    /**
     * Post a signed GRN into stock:
     * - requires both checklists complete and all required sign-offs
     * - blocks Finance/Accountant from posting
     * - creates batches, receives accepted qty as available and held/damaged qty as quarantine
     * - updates PO receiving progress (partly_received / received)
     * - dispatches GoodsReceiptPosted after commit
     */
    public function post(GoodsReceipt $grn, User $poster): GoodsReceipt;
}
