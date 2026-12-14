<?php

namespace App\Modules\Purchasing\Events;

use App\Support\DomainEvent;

class SupplierPaymentPaid extends DomainEvent
{
    public function __construct(
        int $branchId,
        ?int $userId,
        int $supplierPaymentId,
        public readonly string $paymentNo,
        public readonly int $supplierInvoiceId,
        public readonly string $amountPaid,
        public readonly string $withholdingAmount,
    ) {
        parent::__construct($branchId, $userId, 'supplier_payment', $supplierPaymentId);
    }
}
