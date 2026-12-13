<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Models\RoleAssignment;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

class AccessService implements AccessServiceContract
{
    public function __construct(private readonly BranchContextContract $branchContext) {}

    public function can(User $user, string $permission, ?int $branchId = null): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $effectiveBranchId = $branchId ?? $this->branchContext->currentBranchId();

        $roleIds = $this->matchingRoleIds($user->id, $effectiveBranchId);

        if ($roleIds === []) {
            return false;
        }

        return Role::query()
            ->whereIn('id', $roleIds)
            ->whereHas('permissions', static function (Builder $query) use ($permission): void {
                $query->where('name', $permission);
            })
            ->exists();
    }

    /**
     * @param  string|list<string>  $roles
     */
    public function hasRole(User $user, string|array $roles, ?int $branchId = null): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $roleList = is_array($roles) ? $roles : [$roles];
        $effectiveBranchId = $branchId ?? $this->branchContext->currentBranchId();
        $roleIds = $this->matchingRoleIds($user->id, $effectiveBranchId);

        if ($roleIds === []) {
            return false;
        }

        return Role::query()
            ->whereIn('id', $roleIds)
            ->whereIn('name', $roleList)
            ->exists();
    }

    public function assignRole(User $user, Role|string $role, ?int $branchId = null): RoleAssignment
    {
        $roleModel = $role instanceof Role
            ? $role
            : Role::findByName($role, 'web');

        $query = RoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('role_id', $roleModel->id);

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        /** @var RoleAssignment|null $existing */
        $existing = $query->first();

        if ($existing !== null) {
            return $existing;
        }

        /** @var RoleAssignment $created */
        $created = RoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $roleModel->id,
            'branch_id' => $branchId,
        ]);

        return $created;
    }

    public function revokeRole(User $user, Role|string $role, ?int $branchId = null): void
    {
        $roleModel = $role instanceof Role
            ? $role
            : Role::findByName($role, 'web');

        $query = RoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('role_id', $roleModel->id);

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        $query->delete();
    }

    /**
     * @return list<int>
     */
    private function matchingRoleIds(int $userId, ?int $branchId): array
    {
        $query = RoleAssignment::query()->where('user_id', $userId);

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where(static function (Builder $builder) use ($branchId): void {
                $builder->whereNull('branch_id')
                    ->orWhere('branch_id', $branchId);
            });
        }

        /** @var list<int> $ids */
        $ids = $query->pluck('role_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();

        return $ids;
    }
}
