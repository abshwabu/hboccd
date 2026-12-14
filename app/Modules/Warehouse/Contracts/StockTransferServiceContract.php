<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\StockTransfer;

interface StockTransferServiceContract
{
    /**
     * @param  list<array{product_id: int, batch_id: int, qty_units: int}>  $lines
     */
    public function createDraft(
        string $type,
        int $fromLocationId,
        int $toLocationId,
        array $lines,
        User $creator,
        ?string $notes = null,
    ): StockTransfer;

    public function dispatch(StockTransfer $transfer, User $user): StockTransfer;

    public function receive(StockTransfer $transfer, User $receiver): StockTransfer;

    public function cancel(StockTransfer $transfer, User $user, string $reason): StockTransfer;
}
