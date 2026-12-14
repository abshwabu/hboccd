<?php

namespace App\Modules\Purchasing\Events;

use App\Support\DomainEvent;

class SupplierInvoiceRegistered extends DomainEvent
{
    public function __construct(
        int $branchId,
        ?int $userId,
        int $supplierInvoiceId,
        public readonly string $invoiceNo,
        public readonly string $supplierInvoiceNo,
        public readonly string $totalGross,
        public readonly string $totalPayable,
    ) {
        parent::__construct($branchId, $userId, 'supplier_invoice', $supplierInvoiceId);
    }
}
