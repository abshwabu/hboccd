<?php

namespace App\Modules\Empties\DTOs;

final readonly class BottlerEmptiesMovementDTO
{
    /**
     * @param  list<array{type: string, product_id: int|null, qty: int}>  $emptiesReceived
     * @param  list<array{type: string, product_id: int|null, qty: int}>  $emptiesReturned
     */
    public function __construct(
        public int $branchId,
        public int $grnId,
        public string $grnNo,
        public ?int $supplierId,
        public string $movementDate,
        public array $emptiesReceived,
        public array $emptiesReturned,
    ) {}
}
