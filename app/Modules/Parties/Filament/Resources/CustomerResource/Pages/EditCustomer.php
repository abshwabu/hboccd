<?php

namespace App\Modules\Parties\Filament\Resources\CustomerResource\Pages;

use App\Modules\Parties\Filament\Resources\CustomerResource;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;
}
