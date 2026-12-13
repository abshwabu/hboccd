<?php

namespace App\Modules\Parties\Filament\Resources\CustomerResource\Pages;

use App\Modules\Parties\Filament\Resources\CustomerResource;
use App\Modules\Parties\Models\Customer;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = Customer::STATUS_PENDING;
        $data['credit_limit'] = '0.00';
        $data['terms_days'] = 0;
        $data['price_tier_id'] = null;

        return $data;
    }
}
