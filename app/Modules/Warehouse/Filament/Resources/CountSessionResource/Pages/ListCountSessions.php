<?php

namespace App\Modules\Warehouse\Filament\Resources\CountSessionResource\Pages;

use App\Modules\Warehouse\Filament\Resources\CountSessionResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListCountSessions extends ListRecords
{
    protected static string $resource = CountSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
