<?php

namespace App\Modules\Warehouse\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched after commit when a van load dispatch sheet is released.
 * Module 11 (Van sales) consumes this event to initialize the van's opening full goods & empties stock.
 */
class VanLoadReleased implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<array{product_id: int, batch_id: int, qty_units: int}>  $openingFullGoods
     * @param  list<array<string, mixed>>  $emptiesIssued
     */
    public function __construct(
        public readonly int $branchId,
        public readonly int $dispatchSheetId,
        public readonly string $sheetNo,
        public readonly ?int $pickListId,
        public readonly ?int $vanLoadId,
        public readonly string $vehiclePlate,
        public readonly string $driverOrSalesman,
        public readonly ?string $route,
        public readonly array $openingFullGoods,
        public readonly array $emptiesIssued,
        public readonly int $dispatchedBy,
    ) {}
}
