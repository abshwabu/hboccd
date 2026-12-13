<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Filament\Pages\RolePermissionMatrix;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\PermissionRegistry;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);
});

it('seeds all 16 official roles with baseline module.resource.action permissions', function (): void {
    expect(Role::query()->count())->toBe(16);

    foreach (RolesAndPermissionsSeeder::ROLES as $roleName) {
        expect(Role::query()->where('name', $roleName)->exists())->toBeTrue();
    }

    foreach (PermissionRegistry::all() as $permission) {
        expect($permission)->toMatch('/^[a-z_]+\.[a-z_]+\.[a-z_]+$/');
    }

    $ownerRole = Role::findByName('Owner/General Manager', 'web');
    expect($ownerRole->permissions()->count())->toBe(count(PermissionRegistry::all()));
});

it('enforces branch-scoped role assignments and null all-branches assignments via AccessService and Gate', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    $access = app(AccessService::class);
    $context = app(BranchContext::class);

    $cashier = User::factory()->create();
    $access->assignRole($cashier, 'Cashier', $sha->id);

    // Explicit branch check
    expect($access->can($cashier, 'finance.receipts.post', $sha->id))->toBeTrue()
        ->and($access->can($cashier, 'finance.receipts.post', $kof->id))->toBeFalse()
        ->and($access->can($cashier, 'core.users.edit', $sha->id))->toBeFalse();

    // Gate integration with current BranchContext
    $context->setBranch($sha->id);
    expect(Gate::forUser($cashier)->allows('finance.receipts.post'))->toBeTrue()
        ->and(Gate::forUser($cashier)->allows('finance.receipts.post', [$kof->id]))->toBeFalse();

    $context->setBranch($kof->id);
    expect(Gate::forUser($cashier)->allows('finance.receipts.post'))->toBeFalse();

    // Null branch_id grants access across all branches
    $owner = User::factory()->create();
    $access->assignRole($owner, 'Owner/General Manager', null);

    expect($access->can($owner, 'core.branches.edit', $sha->id))->toBeTrue()
        ->and($access->can($owner, 'core.branches.edit', $kof->id))->toBeTrue()
        ->and($owner->canSwitchBranches())->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $sha))->toBeTrue()
        ->and(Gate::forUser($cashier)->allows('update', $sha))->toBeFalse();
});

it('allows later modules to append permissions dynamically through PermissionRegistry::register', function (): void {
    PermissionRegistry::register('sales', ['promo_rebates'], ['view', 'approve', 'view_cost']);
    PermissionRegistry::sync('web');

    expect(Permission::query()->where('name', 'sales.promo_rebates.view')->exists())->toBeTrue()
        ->and(Permission::query()->where('name', 'sales.promo_rebates.approve')->exists())->toBeTrue()
        ->and(Permission::query()->where('name', 'sales.promo_rebates.view_cost')->exists())->toBeTrue();
});

it('exposes the Role & Permission Matrix admin screen and allows authorized edits', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getPages())->toContain(RolePermissionMatrix::class);

    $owner = User::factory()->create();
    $cashier = User::factory()->create();
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $access = app(AccessService::class);
    $access->assignRole($owner, 'Owner/General Manager', null);
    $access->assignRole($cashier, 'Cashier', $sha->id);

    $this->actingAs($cashier)
        ->get('/admin/role-permission-matrix')
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/admin/role-permission-matrix')
        ->assertOk()
        ->assertSee('Role &amp; Permission Matrix', false)
        ->assertSee('core.branches.view');

    $cashierRole = Role::findByName('Cashier', 'web');
    expect($cashierRole->hasPermissionTo('core.branches.view', 'web'))->toBeFalse();

    $this->actingAs($owner);
    $page = new RolePermissionMatrix;
    $page->togglePermission($cashierRole->id, 'core.branches.view');

    expect($cashierRole->fresh()->hasPermissionTo('core.branches.view', 'web'))->toBeTrue();
});
