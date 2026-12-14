<?php

namespace App\Modules\Purchasing\Events;

use App\Support\DomainEvent;

class PurchaseOrderApproved extends DomainEvent
{
    public function __construct(
        int $branchId,
        ?int $userId,
        int $purchaseOrderId,
        public readonly string $poNo,
        public readonly string $totalInclVat,
    ) {
        parent::__construct($branchId, $userId, 'purchase_order', $purchaseOrderId);
    }
}
