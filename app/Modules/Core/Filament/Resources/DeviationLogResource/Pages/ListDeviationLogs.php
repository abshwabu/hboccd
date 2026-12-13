<?php

namespace App\Modules\Core\Filament\Resources\DeviationLogResource\Pages;

use App\Modules\Core\Filament\Resources\DeviationLogResource;
use Filament\Resources\Pages\ListRecords;

class ListDeviationLogs extends ListRecords
{
    protected static string $resource = DeviationLogResource::class;
}
