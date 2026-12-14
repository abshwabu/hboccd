<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\PickLine;
use App\Modules\Warehouse\Models\PickList;

interface PickListServiceContract
{
    /**
     * Create a pick list using FefoAllocator (or pre-allocated FEFO lines) sorted by location path
     * so the picker walks one continuous route.
     *
     * @param  list<array{
     *     product_id: int,
     *     qty_units: int,
     *     drop_sequence?: int,
     *     batch_id?: int|null,
     *     location_id?: int|null,
     * }>  $items
     */
    public function createPickList(
        int $branchId,
        string $sourceType,
        int $sourceId,
        array $items,
        User $creator,
        ?string $truckRouteRef = null,
        ?string $notes = null,
    ): PickList;

    /**
     * Return pick lines ordered for vehicle loading: last drop first (drop_sequence DESC).
     *
     * @return list<PickLine>
     */
    public function loadOrderLines(PickList $pickList): array;

    /**
     * Record physical picked quantities; short-picks require reason S|D|L|O and trigger source adjustment/notification.
     *
     * @param  list<array{
     *     line_id: int,
     *     picked_units: int,
     *     short_reason?: string|null,
     *     notes?: string|null,
     * }>  $pickedLines
     */
    public function submitPick(PickList $pickList, array $pickedLines, User $picker): PickList;

    /**
     * Second-person verification (storekeeper/supervisor) enforcing SoD Rule 5 (picker cannot verify own pick).
     *
     * @param  list<array{line_id: int, verified_units: int, notes?: string|null}>  $verifiedLines
     */
    public function verifyPick(PickList $pickList, array $verifiedLines, User $verifier): PickList;

    /**
     * Mark a verified pick list as loaded onto the vehicle (requires status = verified).
     */
    public function markLoaded(PickList $pickList, User $loader): PickList;

    /**
     * Release the pick list and consume reserved stock (reserved -> issued via StockService).
     */
    public function releasePickList(PickList $pickList, User $actor, bool $consumeReservations = true): PickList;
}
