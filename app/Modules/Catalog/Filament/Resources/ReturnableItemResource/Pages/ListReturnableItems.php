<?php

namespace App\Modules\Catalog\Filament\Resources\ReturnableItemResource\Pages;

use App\Modules\Catalog\Filament\Resources\ReturnableItemResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListReturnableItems extends ListRecords
{
    protected static string $resource = ReturnableItemResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
