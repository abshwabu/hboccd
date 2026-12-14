<?php

namespace App\Modules\Purchasing\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderPolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'purchasing.purchase_orders.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'purchasing.purchase_orders.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'purchasing.purchase_orders.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'purchasing.purchase_orders.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
