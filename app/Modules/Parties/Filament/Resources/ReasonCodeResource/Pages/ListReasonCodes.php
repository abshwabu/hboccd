<?php

namespace App\Modules\Parties\Filament\Resources\ReasonCodeResource\Pages;

use App\Modules\Parties\Filament\Resources\ReasonCodeResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListReasonCodes extends ListRecords
{
    protected static string $resource = ReasonCodeResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
