<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\DispatchSheet;
use App\Modules\Warehouse\Models\PickList;

interface DispatchSheetServiceContract
{
    /**
     * Create a dispatch sheet from a verified pick list (supports van_load, delivery, depot_pickup, stock_transfer).
     *
     * @param  array{
     *     dispatch_type?: string,
     *     vehicle_id: string,
     *     driver_or_salesman: string,
     *     driver_user_id?: int|null,
     *     route?: string|null,
     *     drops?: list<array<string, mixed>>|null,
     *     seal_no?: string|null,
     *     empties_issued?: list<array<string, mixed>>|null,
     *     space_kept_for_returns?: bool,
     *     notes?: string|null,
     * }  $data
     */
    public function createFromPickList(PickList $pickList, array $data, User $loader): DispatchSheet;

    /**
     * Complete the mandatory dispatch_loadout checklist and record joint loading sign-offs
     * (storekeeper + driver/salesman, or storekeeper + customer signature on depot_pickup).
     *
     * @param  array<string, bool>  $checklistAnswers
     */
    public function completeJointLoadAndSignoff(
        DispatchSheet $sheet,
        array $checklistAnswers,
        User $storekeeper,
        string $storekeeperSecret,
        string $driverOrCustomerName,
        ?User $driverUser = null,
        ?string $driverSecret = null,
    ): DispatchSheet;

    /**
     * Release/dispatch the signed-off vehicle. For van_load, records opening full goods & empties
     * and dispatches VanLoadReleased after commit.
     */
    public function dispatch(DispatchSheet $sheet, User $dispatcher, bool $consumeReservations = false): DispatchSheet;
}
