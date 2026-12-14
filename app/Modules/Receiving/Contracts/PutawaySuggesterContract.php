<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use App\Modules\Receiving\DTOs\PutawaySuggestionDTO;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\PutawayTask;

interface PutawaySuggesterContract
{
    /**
     * Compute optimal putaway location suggestions and pallet QR label payloads for each accepted line of a GRN.
     *
     * @return list<PutawaySuggestionDTO>
     */
    public function suggestForGrn(GoodsReceipt $grn): array;

    /**
     * Materialize pending putaway tasks for a posted GRN.
     *
     * @return list<PutawayTask>
     */
    public function createTasksForGrn(GoodsReceipt $grn, User $user): array;

    /**
     * Confirm putaway to the suggested location or override to another location with a mandatory reason.
     * Moves stock from receiving bay to target location via StockServiceContract::transfer().
     */
    public function confirmPutaway(
        PutawayTask $task,
        int $targetLocationId,
        ?string $overrideReason,
        User $storekeeper,
        ?User $forkliftOperator = null,
    ): PutawayTask;
}
