<?php

namespace App\Modules\Catalog\Filament\Resources\ProductResource\Pages;

use App\Models\User;
use App\Modules\Catalog\Filament\Resources\ProductResource;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\PriceApprovalService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function afterCreate(): void
    {
        $state = $this->form->getRawState();
        $bottlerPrice = $state['initial_bottler_unit_price'] ?? null;
        $serviceCharge = $state['initial_service_charge_per_case'] ?? null;

        if (! is_numeric($bottlerPrice) || ! is_numeric($serviceCharge)) {
            return;
        }

        /** @var Product $product */
        $product = $this->record;
        $user = auth()->user();

        /** @var PriceComponent $component */
        $component = PriceComponent::query()->create([
            'product_id' => $product->id,
            'bottler_unit_price' => (string) $bottlerPrice,
            'service_charge_per_case' => (string) $serviceCharge,
            'effective_from' => CarbonImmutable::now('Africa/Addis_Ababa')->toDateString(),
            'proposed_by' => $user instanceof User ? $user->id : null,
            'approved_by' => null,
        ]);

        if ($user instanceof User) {
            app(PriceApprovalService::class)->proposePriceComponent($component, $user);
        }
    }
}
