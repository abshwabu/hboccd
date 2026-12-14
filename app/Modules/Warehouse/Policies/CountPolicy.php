<?php

namespace App\Modules\Warehouse\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class CountPolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'warehouse.counts.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'warehouse.counts.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'warehouse.counts.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'warehouse.counts.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
