<?php

namespace App\Modules\Core\Policies;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use Illuminate\Database\Eloquent\Model;

/**
 * Base Filament/Gate policy delegating authorization to Core's branch-aware AccessService.
 */
abstract class ModuleResourcePolicy
{
    protected string $module = 'core';

    protected string $resource = '';

    public function __construct(protected readonly AccessServiceContract $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, "{$this->module}.{$this->resource}.view");
    }

    public function view(User $user, Model $record): bool
    {
        return $this->access->can($user, "{$this->module}.{$this->resource}.view", $this->recordBranchId($record));
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, "{$this->module}.{$this->resource}.create");
    }

    public function update(User $user, Model $record): bool
    {
        return $this->access->can($user, "{$this->module}.{$this->resource}.edit", $this->recordBranchId($record));
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->access->can($user, "{$this->module}.{$this->resource}.edit", $this->recordBranchId($record));
    }

    protected function recordBranchId(Model $record): ?int
    {
        $branchId = $record->getAttribute('branch_id');

        return is_numeric($branchId) ? (int) $branchId : null;
    }
}
