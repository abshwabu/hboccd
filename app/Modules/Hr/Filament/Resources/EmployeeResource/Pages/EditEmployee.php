<?php

namespace App\Modules\Hr\Filament\Resources\EmployeeResource\Pages;

use App\Modules\Hr\Filament\Resources\EmployeeResource;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;
}
