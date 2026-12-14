<?php

namespace App\Modules\Receiving\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class GateLogPolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'receiving.gate_logs.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, 'receiving.gate_logs.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'receiving.gate_logs.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, 'receiving.gate_logs.edit');
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
