<?php

namespace App\Modules\Parties\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class CustomerPolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'parties.customers.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'parties.customers.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'parties.customers.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'parties.customers.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function approve(User $user): bool
    {
        return $this->access->can($user, 'parties.customers.approve');
    }

    public function viewPii(User $user): bool
    {
        return $this->access->can($user, 'parties.customers.view_pii');
    }
}
