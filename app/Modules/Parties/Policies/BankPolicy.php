<?php

namespace App\Modules\Parties\Policies;

class BankPolicy extends AbstractPartiesResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'banks';
    }
}
