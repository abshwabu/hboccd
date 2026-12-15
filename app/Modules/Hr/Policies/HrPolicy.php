<?php

namespace App\Modules\Hr\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class HrPolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'hr.employees.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->access->can($user, 'hr.employees.view', $this->branchIdOf($model));
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'hr.employees.create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->access->can($user, 'hr.employees.edit', $this->branchIdOf($model));
    }

    private function branchIdOf(Model $model): ?int
    {
        $branchId = $model->getAttribute('branch_id');

        return is_numeric($branchId) ? (int) $branchId : null;
    }
}
