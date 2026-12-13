<?php

namespace App\Modules\Parties\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

abstract class AbstractPartiesResourcePolicy
{
    public function __construct(private readonly AccessServiceContract $access) {}

    abstract protected function resourceKey(): string;

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, "parties.{$this->resourceKey()}.view");
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, "parties.{$this->resourceKey()}.view");
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, "parties.{$this->resourceKey()}.create");
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, "parties.{$this->resourceKey()}.edit");
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
