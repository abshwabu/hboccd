<?php

namespace App\Modules\Van\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class VanPolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'van.loads.view')
            || $this->access->can($user, 'van.settlements.view');
    }

    public function view(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'van.loads.view', $branchId)
            || $this->access->can($user, 'van.settlements.view', $branchId);
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'van.loads.create')
            || $this->access->can($user, 'van.settlements.create');
    }

    public function update(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'van.loads.edit', $branchId)
            || $this->access->can($user, 'van.settlements.edit', $branchId);
    }

    public function approve(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'van.loads.approve', $branchId)
            || $this->access->can($user, 'van.settlements.approve', $branchId);
    }

    public function post(User $user, Model $model): bool
    {
        $branchId = $this->branchId($model);

        return $this->access->can($user, 'van.settlements.post', $branchId);
    }

    private function branchId(Model $model): ?int
    {
        $val = $model->getAttribute('branch_id');

        return is_numeric($val) ? (int) $val : null;
    }
}
