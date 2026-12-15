<?php

namespace App\Modules\Van\Listeners;

use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripEmptiesLine;
use App\Modules\Van\Models\TripLoadLine;
use App\Modules\Warehouse\Events\VanLoadReleased;
use Illuminate\Support\Facades\DB;

/**
 * Consumes Module 10's VanLoadReleased event to populate the van trip's opening full goods & empties stock.
 */
class SyncOpeningLoadOnVanLoadReleased
{
    public function handle(VanLoadReleased $event): void
    {
        if ($event->vanLoadId === null) {
            return;
        }

        /** @var Trip|null $trip */
        $trip = Trip::withoutGlobalScopes()->find($event->vanLoadId);
        if ($trip === null) {
            return;
        }

        DB::transaction(function () use ($trip, $event): void {
            // Aggregate opening full goods by product_id
            $byProduct = [];
            foreach ($event->openingFullGoods as $fg) {
                $pId = (int) $fg['product_id'];
                $byProduct[$pId] = ($byProduct[$pId] ?? 0) + (int) $fg['qty_units'];
            }

            foreach ($byProduct as $productId => $units) {
                TripLoadLine::query()->updateOrCreate(
                    ['trip_id' => $trip->id, 'product_id' => $productId],
                    ['opening_units' => $units],
                );
            }

            // Record opening empties issued on the van
            foreach ($event->emptiesIssued as $emp) {
                $itemId = isset($emp['returnable_item_id']) ? (int) $emp['returnable_item_id'] : 0;
                $qty = isset($emp['qty']) ? (int) $emp['qty'] : 0;
                if ($itemId > 0 && $qty > 0) {
                    TripEmptiesLine::query()->updateOrCreate(
                        [
                            'trip_id' => $trip->id,
                            'returnable_item_id' => $itemId,
                            'condition' => TripEmptiesLine::CONDITION_GOOD,
                        ],
                        ['opening_qty' => $qty],
                    );
                }
            }

            $trip->forceFill([
                'dispatch_sheet_id' => $event->dispatchSheetId,
                'status' => Trip::STATUS_ON_ROUTE,
            ])->save();
        });
    }
}
