<?php

namespace App\Modules\Catalog\Filament\Resources\PriceComponentResource\Pages;

use App\Models\User;
use App\Modules\Catalog\Filament\Resources\PriceComponentResource;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Services\PriceApprovalService;
use Filament\Resources\Pages\CreateRecord;

class CreatePriceComponent extends CreateRecord
{
    protected static string $resource = PriceComponentResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['proposed_by'] = auth()->id();
        $data['approved_by'] = null;

        return $data;
    }

    protected function afterCreate(): void
    {
        $user = auth()->user();
        if ($user instanceof User && $this->record instanceof PriceComponent) {
            app(PriceApprovalService::class)->proposePriceComponent($this->record, $user);
        }
    }
}
