<?php

namespace App\Modules\Parties\Policies;

class RoutePolicy extends AbstractPartiesResourcePolicy
{
    protected function resourceKey(): string
    {
        return 'routes';
    }
}
