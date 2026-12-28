<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Filament\Pages\Auth\EditProfile;
use App\Modules\Core\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('authenticated user can change their password with valid current password', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create([
        'name' => 'Abebe Kebede',
        'username' => 'abebe.sha',
        'email' => 'abebe@hboccd.test',
        'password' => 'OldPassword123!',
    ]);
    $user->branches()->attach($branch->id, ['is_default' => true]);

    app(BranchContextContract::class)->setBranch($branch->id);
    $this->actingAs($user);

    $this->get('/admin/profile')
        ->assertSuccessful()
        ->assertSee('Change Password');

    Livewire::test(EditProfile::class)
        ->fillForm([
            'name' => 'Abebe Kebede',
            'email' => 'abebe@hboccd.test',
            'current_password' => 'OldPassword123!',
            'password' => 'NewSecurePass456!',
            'passwordConfirmation' => 'NewSecurePass456!',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();
    expect(Hash::check('NewSecurePass456!', $user->password))->toBeTrue();
    expect(Hash::check('OldPassword123!', $user->password))->toBeFalse();
});

test('password change fails when current password is incorrect or missing', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create([
        'password' => 'OldPassword123!',
    ]);
    $user->branches()->attach($branch->id, ['is_default' => true]);

    app(BranchContextContract::class)->setBranch($branch->id);
    $this->actingAs($user);

    $this->get('/admin/profile')
        ->assertSuccessful()
        ->assertSee('Change Password');

    Livewire::test(EditProfile::class)
        ->fillForm([
            'name' => $user->name,
            'email' => $user->email,
            'current_password' => 'WrongPassword!',
            'password' => 'NewSecurePass456!',
            'passwordConfirmation' => 'NewSecurePass456!',
        ])
        ->call('save')
        ->assertHasFormErrors(['current_password']);

    $user->refresh();
    expect(Hash::check('OldPassword123!', $user->password))->toBeTrue();
});

test('user can update profile details without changing password', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    $user = User::factory()->create([
        'name' => 'Original Name',
        'phone' => '+251911000001',
        'password' => 'OldPassword123!',
    ]);
    $user->branches()->attach($branch->id, ['is_default' => true]);

    app(BranchContextContract::class)->setBranch($branch->id);
    $this->actingAs($user);

    $this->get('/admin/profile')
        ->assertSuccessful()
        ->assertSee('Change Password');

    Livewire::test(EditProfile::class)
        ->fillForm([
            'name' => 'Updated Name',
            'phone' => '+251911999999',
            'email' => $user->email,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();
    expect($user->name)->toBe('Updated Name');
    expect($user->phone)->toBe('+251911999999');
    expect(Hash::check('OldPassword123!', $user->password))->toBeTrue();
});
