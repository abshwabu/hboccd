<?php

namespace App\Modules\Receiving\Filament\Resources\GateLogResource\Pages;

use App\Modules\Receiving\Filament\Resources\GateLogResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListGateLogs extends ListRecords
{
    protected static string $resource = GateLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
