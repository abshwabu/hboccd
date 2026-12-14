<?php

namespace App\Modules\Warehouse\Events;

use App\Support\DomainEvent;

class StockMoved extends DomainEvent
{
    /**
     * @param  list<int>  $ledgerEntryIds
     */
    public function __construct(
        ?int $branchId,
        ?int $userId,
        string $sourceType,
        int|string $sourceId,
        public readonly string $operation,
        public readonly int $productId,
        public readonly int $qtyUnits,
        public readonly array $ledgerEntryIds,
        public readonly string $documentNo,
    ) {
        parent::__construct(
            branch_id: $branchId,
            user_id: $userId,
            source_type: $sourceType,
            source_id: $sourceId,
        );
    }
}
