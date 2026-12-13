<?php

namespace App\Modules\Parties\Policies;

class SupplierPolicy extends AbstractPartiesResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'suppliers';
    }
}
