<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Sales\Contracts\PickListFactory;
use App\Modules\Sales\DTOs\PickListResultDTO;
use App\Modules\Sales\DTOs\SalesOrderPickRequestDTO;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Models\PickList;

/**
 * Real Module 10 implementation of Sales\Contracts\PickListFactory.
 * Creates and tracks real pick_lists/pick_lines records; honors demo_instant_dispatch setting when enabled.
 */
class RealPickListFactory implements PickListFactory
{
    public function __construct(
        private readonly PickListServiceContract $pickLists,
        private readonly SettingsContract $settings,
    ) {}

    public function createForOrder(SalesOrderPickRequestDTO $request, User $actor): PickListResultDTO
    {
        /** @var PickList|null $existing */
        $existing = PickList::withoutGlobalScopes()
            ->where('branch_id', $request->branchId)
            ->where('source_type', PickList::SOURCE_SALES_ORDER)
            ->where('source_id', $request->salesOrderId)
            ->where('status', '!=', PickList::STATUS_CANCELLED)
            ->latest('id')
            ->first();

        if ($existing !== null) {
            if (in_array($existing->status, [PickList::STATUS_VERIFIED, PickList::STATUS_LOADED, PickList::STATUS_RELEASED], true)) {
                return new PickListResultDTO(
                    pickListRef: $existing->pick_no,
                    status: 'verified',
                    instantDispatch: false,
                );
            }

            $instant = (bool) ($this->settings->get('demo_instant_dispatch', $request->branchId) ?? false);
            if ($instant) {
                $existing->forceFill(['status' => PickList::STATUS_VERIFIED])->save();

                return new PickListResultDTO(
                    pickListRef: $existing->pick_no,
                    status: 'verified',
                    instantDispatch: true,
                );
            }

            return new PickListResultDTO(
                pickListRef: $existing->pick_no,
                status: 'pending',
                instantDispatch: false,
            );
        }

        $pickList = $this->pickLists->createPickList(
            branchId: $request->branchId,
            sourceType: PickList::SOURCE_SALES_ORDER,
            sourceId: $request->salesOrderId,
            items: $request->allocations,
            creator: $actor,
            truckRouteRef: $request->truckRouteRef,
            notes: "Pick list for sales order {$request->orderNo}",
        );

        $instant = (bool) ($this->settings->get('demo_instant_dispatch', $request->branchId) ?? false);
        if ($instant) {
            $pickList->forceFill(['status' => PickList::STATUS_VERIFIED])->save();

            return new PickListResultDTO(
                pickListRef: $pickList->pick_no,
                status: 'verified',
                instantDispatch: true,
            );
        }

        return new PickListResultDTO(
            pickListRef: $pickList->pick_no,
            status: 'pending',
            instantDispatch: false,
        );
    }
}
