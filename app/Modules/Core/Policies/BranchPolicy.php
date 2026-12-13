<?php

namespace App\Modules\Core\Policies;

class BranchPolicy extends ModuleResourcePolicy
{
    protected string $module = 'core';

    protected string $resource = 'branches';
}
