<?php

namespace App\Modules\Fleet\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class FleetPolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'fleet.vehicles.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->access->can($user, 'fleet.vehicles.view', $this->branchIdOf($model));
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'fleet.vehicles.create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->access->can($user, 'fleet.vehicles.edit', $this->branchIdOf($model));
    }

    private function branchIdOf(Model $model): ?int
    {
        $branchId = $model->getAttribute('branch_id');

        return is_numeric($branchId) ? (int) $branchId : null;
    }
}
