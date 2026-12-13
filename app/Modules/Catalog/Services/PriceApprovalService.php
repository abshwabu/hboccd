<?php

namespace App\Modules\Catalog\Services;

use App\Models\User;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Enforces proposal/approval workflow and SoD Rule 10 for price components and price list items.
 * Only approved rows become effective in the price engine.
 */
class PriceApprovalService
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
    ) {}

    public function proposePriceComponent(PriceComponent $component, User $proposer): PriceComponent
    {
        $component->forceFill([
            'proposed_by' => $proposer->id,
            'approved_by' => null,
        ])->save();

        $this->sod->assertAndRecord(
            $proposer,
            SodActions::PRICE_CHANGE_PROPOSE,
            "price_component:{$component->id}",
            $component,
        );

        return $component;
    }

    /**
     * @throws AuthorizationException
     */
    public function approvePriceComponent(PriceComponent $component, User $approver): PriceComponent
    {
        if (! $this->access->can($approver, 'catalog.price_lists.approve')) {
            throw new AuthorizationException('User lacks [catalog.price_lists.approve] permission.');
        }

        if ($component->proposed_by !== null && $component->proposed_by === $approver->id) {
            throw new AuthorizationException('SoD Rule 10: The proposer of a price change cannot approve it.');
        }

        $chainKey = "price_component:{$component->id}";

        return DB::transaction(function () use ($component, $approver, $chainKey): PriceComponent {
            $this->sod->assertAndRecord($approver, SodActions::PRICE_CHANGE_APPROVE, $chainKey, $component);

            $fromDate = CarbonImmutable::instance($component->effective_from);
            $closingDate = $fromDate->subDay()->toDateString();

            PriceComponent::query()
                ->where('product_id', $component->product_id)
                ->where('id', '!=', $component->id)
                ->whereNotNull('approved_by')
                ->whereDate('effective_from', '<', $fromDate->toDateString())
                ->where(static function (Builder $query) use ($fromDate): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $fromDate->toDateString());
                })
                ->update(['effective_to' => $closingDate]);

            $component->forceFill([
                'approved_by' => $approver->id,
            ])->save();

            return $component;
        });
    }

    public function proposePriceListItem(PriceListItem $item, User $proposer): PriceListItem
    {
        $item->forceFill([
            'proposed_by' => $proposer->id,
            'approved_by' => null,
        ])->save();

        $this->sod->assertAndRecord(
            $proposer,
            SodActions::PRICE_CHANGE_PROPOSE,
            "price_list_item:{$item->id}",
            $item,
        );

        return $item;
    }

    /**
     * @throws AuthorizationException
     */
    public function approvePriceListItem(PriceListItem $item, User $approver): PriceListItem
    {
        if (! $this->access->can($approver, 'catalog.price_lists.approve')) {
            throw new AuthorizationException('User lacks [catalog.price_lists.approve] permission.');
        }

        if ($item->proposed_by !== null && $item->proposed_by === $approver->id) {
            throw new AuthorizationException('SoD Rule 10: The proposer of a price change cannot approve it.');
        }

        $chainKey = "price_list_item:{$item->id}";

        return DB::transaction(function () use ($item, $approver, $chainKey): PriceListItem {
            $this->sod->assertAndRecord($approver, SodActions::PRICE_CHANGE_APPROVE, $chainKey, $item);

            $fromDate = CarbonImmutable::instance($item->effective_from);
            $closingDate = $fromDate->subDay()->toDateString();

            PriceListItem::query()
                ->where('price_list_id', $item->price_list_id)
                ->where('product_id', $item->product_id)
                ->where('min_qty_cases', $item->min_qty_cases)
                ->where('id', '!=', $item->id)
                ->whereNotNull('approved_by')
                ->whereDate('effective_from', '<', $fromDate->toDateString())
                ->where(static function (Builder $query) use ($fromDate): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $fromDate->toDateString());
                })
                ->update(['effective_to' => $closingDate]);

            $item->forceFill([
                'approved_by' => $approver->id,
            ])->save();

            return $item;
        });
    }
}
