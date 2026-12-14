<?php

namespace App\Modules\Purchasing\Contracts;

use App\Models\User;
use App\Modules\Purchasing\DTOs\ReplenishmentSuggestionDTO;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\ReplenishmentFlag;
use Carbon\CarbonInterface;

interface ReplenishmentSuggesterContract
{
    /**
     * Compute replenishment suggestions for a branch.
     *
     * @param  array{window_days?: int, lead_time_days?: int, as_of?: CarbonInterface|string|null}  $options
     * @return list<ReplenishmentSuggestionDTO>
     */
    public function suggestForBranch(int $branchId, array $options = []): array;

    public function setUrgentFlag(
        int $branchId,
        int $productId,
        bool $isUrgent,
        int $urgentCases = 0,
        ?string $note = null,
        ?User $user = null,
    ): ReplenishmentFlag;

    /**
     * Create a draft Purchase Order from selected replenishment items.
     *
     * @param  list<array{product_id: int, qty_cases: int}>  $items
     */
    public function createDraftPo(
        int $branchId,
        array $items,
        User $user,
        ?int $supplierId = null,
        ?string $notes = null,
    ): PurchaseOrder;
}
