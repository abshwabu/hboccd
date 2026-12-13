<?php

namespace App\Modules\Core\Policies;

class DeviationLogPolicy extends ModuleResourcePolicy
{
    protected string $module = 'core';

    protected string $resource = 'deviations';
}
