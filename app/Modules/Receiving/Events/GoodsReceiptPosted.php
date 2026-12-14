<?php

namespace App\Modules\Receiving\Events;

use App\Modules\Receiving\Models\GoodsReceipt;
use App\Support\DomainEvent;

class GoodsReceiptPosted extends DomainEvent
{
    /**
     * @param  list<array{
     *     product_id: int,
     *     batch_id: int|null,
     *     accepted_cases: int,
     *     quarantined_cases: int,
     *     unit_price: string,
     *     accepted_value: string,
     * }>  $lines
     */
    public function __construct(
        int $branchId,
        int $userId,
        public readonly int $grnId,
        public readonly string $grnNo,
        public readonly ?int $poId,
        public readonly ?int $supplierId,
        public readonly array $lines,
        public readonly string $totalAcceptedValue,
    ) {
        parent::__construct(
            branch_id: $branchId,
            user_id: $userId,
            source_type: GoodsReceipt::class,
            source_id: $grnId,
        );
    }
}
