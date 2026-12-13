<?php

namespace App\Modules\Catalog\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

class CatalogResourcePolicy
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly string $resource = 'products',
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, "catalog.{$this->resource}.view");
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, "catalog.{$this->resource}.view");
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, "catalog.{$this->resource}.create");
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, "catalog.{$this->resource}.edit");
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->access->can($user, "catalog.{$this->resource}.edit");
    }
}
