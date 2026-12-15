<?php

namespace App\Modules\Finance\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class FinancePolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'finance.journals.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->access->can($user, 'finance.journals.view', $this->branchIdOf($model));
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'finance.journals.create');
    }

    public function post(User $user, Model $model): bool
    {
        return $this->access->can($user, 'finance.journals.post', $this->branchIdOf($model));
    }

    public function reverse(User $user, Model $model): bool
    {
        return $this->access->can($user, 'finance.journals.reverse', $this->branchIdOf($model));
    }

    private function branchIdOf(Model $model): ?int
    {
        $branchId = $model->getAttribute('branch_id');

        return is_numeric($branchId) ? (int) $branchId : null;
    }
}
