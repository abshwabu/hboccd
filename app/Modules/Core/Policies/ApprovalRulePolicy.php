<?php

namespace App\Modules\Core\Policies;

class ApprovalRulePolicy extends ModuleResourcePolicy
{
    protected string $module = 'core';

    protected string $resource = 'approval_rules';
}
