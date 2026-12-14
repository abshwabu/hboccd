<?php

namespace App\Modules\Warehouse\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class WarehouseStructurePolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'warehouse.stock.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'warehouse.stock.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'warehouse.stock.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'warehouse.stock.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
