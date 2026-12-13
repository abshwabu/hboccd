<?php

namespace App\Modules\Parties\Policies;

class ReasonCodePolicy extends AbstractPartiesResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'reason_codes';
    }
}
