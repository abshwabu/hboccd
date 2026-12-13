<?php

namespace App\Modules\Core\Policies;

class AuditLogPolicy extends ModuleResourcePolicy
{
    protected string $module = 'core';

    protected string $resource = 'audit_logs';
}
