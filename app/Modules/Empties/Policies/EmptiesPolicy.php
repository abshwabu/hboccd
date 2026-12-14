<?php

namespace App\Modules\Empties\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class EmptiesPolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'empties.empties_returns.view')
            || $this->access->can($user, 'empties.empties_ledger.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'empties.empties_returns.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'empties.empties_returns.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
