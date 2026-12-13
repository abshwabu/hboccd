<?php

namespace App\Modules\Core\Policies;

class UserPolicy extends ModuleResourcePolicy
{
    protected string $module = 'core';

    protected string $resource = 'users';
}
