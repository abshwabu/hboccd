<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Sales\Contracts\PickListFactory;
use App\Modules\Sales\DTOs\PickListResultDTO;
use App\Modules\Sales\Models\SalesOrder;

/**
 * Default PickListFactory (Module 10 overrides with physical picking & verification).
 * Marks picked and verified instantly ONLY when the setting `demo_instant_dispatch` is enabled.
 */
class DefaultPickListFactory implements PickListFactory
{
    public function __construct(
        private readonly SettingsContract $settings,
    ) {}

    public function createForOrder(SalesOrder $order, User $actor): PickListResultDTO
    {
        $instant = (bool) ($this->settings->get('demo_instant_dispatch', $order->branch_id) ?? false);
        $ref = sprintf('PL-%s', $order->order_no);

        if ($instant) {
            $order->forceFill(['status' => SalesOrder::STATUS_VERIFIED])->save();

            return new PickListResultDTO(
                pickListRef: $ref,
                status: 'verified',
                instantDispatch: true,
            );
        }

        return new PickListResultDTO(
            pickListRef: $ref,
            status: 'pending',
            instantDispatch: false,
        );
    }
}
