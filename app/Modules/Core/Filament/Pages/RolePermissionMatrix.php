<?php

namespace App\Modules\Core\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Services\PermissionRegistry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionMatrix extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Role & Permission Matrix';

    protected static ?string $title = 'Role & Permission Matrix';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'role-permission-matrix';

    protected static string $view = 'filament.pages.role-permission-matrix';

    public string $selectedModule = 'core';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return app(AccessServiceContract::class)->can($user, 'core.roles.view');
    }

    /**
     * @return list<string>
     */
    public function getModulesProperty(): array
    {
        return array_keys(PermissionRegistry::grouped());
    }

    /**
     * @return Collection<int, Role>
     */
    public function getRolesProperty(): Collection
    {
        return Role::query()->with('permissions')->orderBy('name')->get();
    }

    /**
     * @return list<string>
     */
    public function getModulePermissionsProperty(): array
    {
        $grouped = PermissionRegistry::grouped();
        $resources = $grouped[$this->selectedModule] ?? [];
        $permissions = [];

        foreach ($resources as $resource => $actions) {
            foreach ($actions as $action) {
                $permissions[] = "{$this->selectedModule}.{$resource}.{$action}";
            }
        }

        return $permissions;
    }

    public function canEditMatrix(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'core.roles.edit');
    }

    public function togglePermission(int $roleId, string $permissionName): void
    {
        if (! $this->canEditMatrix()) {
            abort(403, 'You are not authorized to modify role permissions.');
        }

        /** @var Role $role */
        $role = Role::query()->findOrFail($roleId);
        Permission::findOrCreate($permissionName, 'web');

        if ($role->hasPermissionTo($permissionName, 'web')) {
            $role->revokePermissionTo($permissionName);
        } else {
            $role->givePermissionTo($permissionName);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Notification::make()
            ->title("Updated {$role->name}: {$permissionName}")
            ->success()
            ->send();
    }
}
