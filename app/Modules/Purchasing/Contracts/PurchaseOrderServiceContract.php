<?php

namespace App\Modules\Purchasing\Contracts;

use App\Models\User;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

interface PurchaseOrderServiceContract
{
    public function recalculateTotals(PurchaseOrder $po): PurchaseOrder;

    public function overrideLinePrice(
        PurchaseOrderLine $line,
        string $newUnitPrice,
        string $reason,
        User $user,
    ): PurchaseOrderLine;

    public function check(PurchaseOrder $po, User $checker): PurchaseOrder;

    public function approve(PurchaseOrder $po, User $approver): PurchaseOrder;

    public function markSent(PurchaseOrder $po, User $user): PurchaseOrder;

    /**
     * @param  array<int, int>  $confirmedCasesByLineId  Map of purchase_order_line_id => confirmed_cases
     */
    public function recordBottlerConfirmation(
        PurchaseOrder $po,
        array $confirmedCasesByLineId,
        CarbonInterface|string $confirmedDeliveryDate,
        User $user,
        ?string $bottlerOrderRef = null,
        ?string $loadNumber = null,
    ): PurchaseOrder;

    public function cancel(PurchaseOrder $po, User $user, string $reason): PurchaseOrder;

    /**
     * Contract for Module 06 (Receiving): asserts that an unordered GRN (no PO) has an approved
     * Deviation Log entry (`unordered_receipt`) approved by the Owner/General Manager.
     */
    public function assertUnorderedReceiptAllowed(int $branchId, Model $grnDocument): void;

    /**
     * Contract for Module 06 (Receiving): updates received_cases on PO lines and advances PO status
     * to `partly_received` or `received`.
     *
     * @param  array<int, int>  $receivedCasesByProductId
     */
    public function recordReceivingProgress(int $purchaseOrderId, array $receivedCasesByProductId): PurchaseOrder;
}
