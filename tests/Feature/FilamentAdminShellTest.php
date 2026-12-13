<?php

use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;

it('registers the admin panel at /admin with expected branding, groups, and disabled global search', function (): void {
    $panel = Filament::getPanel('admin');

    $groupLabels = array_values(array_map(
        static fn (NavigationGroup|string $group): string => $group instanceof NavigationGroup
            ? (string) $group->getLabel()
            : $group,
        $panel->getNavigationGroups(),
    ));

    expect($panel->getId())->toBe('admin')
        ->and($panel->getPath())->toBe('admin')
        ->and($panel->isDefault())->toBeTrue()
        ->and($panel->getBrandName())->toBe('Haji Buno OCCD ERP')
        ->and($panel->getGlobalSearchProvider())->toBeNull()
        ->and($groupLabels)->toBe([
            'Operations',
            'Purchasing',
            'Warehouse',
            'Empties',
            'Sales',
            'Van',
            'Credit',
            'Finance',
            'HR',
            'Fleet',
            'Reports',
            'Administration',
        ])
        ->and($groupLabels)->toBe(AdminPanelProvider::NAVIGATION_GROUPS);
});

it('redirects guests to /admin/login and renders the branded login screen', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');

    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Haji Buno OCCD ERP');
});

it('renders the admin dashboard with the top-bar branch switcher slot for authenticated users', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertSee('Haji Buno OCCD ERP')
        ->assertSee('data-slot="branch-switcher"', false);
});
