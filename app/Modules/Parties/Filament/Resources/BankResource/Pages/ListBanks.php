<?php

namespace App\Modules\Parties\Filament\Resources\BankResource\Pages;

use App\Modules\Parties\Filament\Resources\BankResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListBanks extends ListRecords
{
    protected static string $resource = BankResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
