<?php

namespace App\Modules\Credit\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class CreditPolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'credit.accounts.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->access->can($user, 'credit.accounts.view', $this->branchIdOf($model));
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'credit.accounts.create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->access->can($user, 'credit.accounts.edit', $this->branchIdOf($model));
    }

    public function approve(User $user, Model $model): bool
    {
        return $this->access->can($user, 'credit.accounts.approve', $this->branchIdOf($model));
    }

    private function branchIdOf(Model $model): ?int
    {
        $branchId = $model->getAttribute('branch_id');

        return is_numeric($branchId) ? (int) $branchId : null;
    }
}
