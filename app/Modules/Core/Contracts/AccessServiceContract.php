<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;

interface AccessServiceContract
{
    public function can(User $user, string $permission, ?int $branchId = null): bool;

    /**
     * @param  string|list<string>  $roles
     */
    public function hasRole(User $user, string|array $roles, ?int $branchId = null): bool;
}
