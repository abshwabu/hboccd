<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Exceptions\ConsolidatedModeWriteException;
use App\Modules\Core\Filament\Resources\BranchResource;
use App\Modules\Core\Filament\Resources\UserResource;
use App\Modules\Core\Http\Middleware\ApplyBranchAndSessionPolicy;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AuthService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\PasswordPolicy;
use App\Modules\Core\Services\TotpService;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class ScopedTestRecord extends Model
{
    use BelongsToBranch;

    protected $table = 'scoped_test_records';

    protected $guarded = [];
}

beforeEach(function (): void {
    $this->seed(BranchSeeder::class);
});

it('seeds SHA (Shashemene) and KOF (Kofele) branches idempotently', function (): void {
    $this->seed(BranchSeeder::class);

    expect(Branch::query()->count())->toBe(2)
        ->and(Branch::query()->where('code', 'SHA')->value('name'))->toBe('Shashemene')
        ->and(Branch::query()->where('code', 'KOF')->value('name'))->toBe('Kofele');
});

it('signs in by username or phone, tracks last_login_at, and locks out after 5 failed attempts for 15 minutes', function (): void {
    $authService = app(AuthService::class);
    $user = User::factory()->create([
        'username' => 'abebe.sha',
        'phone' => '+251911223344',
        'password' => 'StrongPass#2026',
    ]);

    $byUsername = $authService->attemptLogin('abebe.sha', 'StrongPass#2026');
    expect($byUsername->id)->toBe($user->id)
        ->and($byUsername->last_login_at)->not->toBeNull();

    $byPhone = $authService->attemptLogin('+251911223344', 'StrongPass#2026');
    expect($byPhone->id)->toBe($user->id);

    for ($i = 1; $i <= 5; $i++) {
        expect(fn (): User => $authService->attemptLogin('abebe.sha', 'WrongPassword!1'))
            ->toThrow(ValidationException::class);
    }

    $user->refresh();
    expect($user->failed_login_attempts)->toBe(5)
        ->and($user->isLocked())->toBeTrue()
        ->and((int) round(CarbonImmutable::now()->diffInMinutes($user->locked_until)))->toBeGreaterThanOrEqual(14);

    // Even the correct password is rejected while locked
    expect(fn (): User => $authService->attemptLogin('abebe.sha', 'StrongPass#2026'))
        ->toThrow(ValidationException::class, 'locked');

    // After 15 minutes pass, login succeeds and resets failed_login_attempts
    $this->travel(16)->minutes();

    $unlocked = $authService->attemptLogin('abebe.sha', 'StrongPass#2026');
    expect($unlocked->failed_login_attempts)->toBe(0)
        ->and($unlocked->locked_until)->toBeNull();
});

it('enforces password policy and supports optional TOTP two-factor authentication', function (): void {
    $weak = Validator::make(['password' => 'short'], ['password' => [PasswordPolicy::rule()]]);
    $strong = Validator::make(['password' => 'ValidPass#2026'], ['password' => [PasswordPolicy::rule()]]);

    expect($weak->fails())->toBeTrue()
        ->and($strong->passes())->toBeTrue();

    $totp = app(TotpService::class);
    $secret = $totp->generateSecret();
    $code = $totp->generateCode($secret);

    expect($totp->provisioningUri('abebe.sha', $secret))->toContain('otpauth://totp/')
        ->and($totp->verify($secret, $code))->toBeTrue()
        ->and($totp->verify($secret, '000000'))->toBeFalse();

    $user = User::factory()->create([
        'username' => 'totp.user',
        'password' => 'ValidPass#2026',
        'two_factor_secret' => $secret,
        'two_factor_confirmed_at' => now(),
    ]);

    $authService = app(AuthService::class);

    expect(fn (): User => $authService->attemptLogin('totp.user', 'ValidPass#2026'))
        ->toThrow(ValidationException::class);

    expect($authService->attemptLogin('totp.user', 'ValidPass#2026', $code)->id)->toBe($user->id);
});

it('enforces BelongsToBranch global scope and blocks writes in Consolidated mode', function (): void {
    Schema::create('scoped_test_records', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('branch_id');
        $table->string('title');
        $table->timestamps();
    });

    try {
        $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
        $kof = Branch::query()->where('code', 'KOF')->firstOrFail();
        $context = app(BranchContext::class);

        $context->setBranch($sha->id);
        $shaRecord = ScopedTestRecord::query()->create(['title' => 'SHA Order']);

        expect($shaRecord->branch_id)->toBe($sha->id);

        $context->setBranch($kof->id);
        $kofRecord = ScopedTestRecord::query()->create(['title' => 'KOF Order']);

        expect($kofRecord->branch_id)->toBe($kof->id)
            ->and(ScopedTestRecord::query()->pluck('title')->all())->toBe(['KOF Order']);

        $context->setBranch($sha->id);
        expect(ScopedTestRecord::query()->pluck('title')->all())->toBe(['SHA Order']);

        // Consolidated mode reads across all branches but rejects all writes
        $context->setConsolidated();
        expect(ScopedTestRecord::query()->orderBy('id')->pluck('title')->all())
            ->toBe(['SHA Order', 'KOF Order']);

        expect(fn () => ScopedTestRecord::query()->create(['branch_id' => $sha->id, 'title' => 'Blocked']))
            ->toThrow(ConsolidatedModeWriteException::class);

        expect(fn () => $shaRecord->update(['title' => 'Mutated']))
            ->toThrow(ConsolidatedModeWriteException::class);

        expect(fn () => $shaRecord->delete())
            ->toThrow(ConsolidatedModeWriteException::class);
    } finally {
        app(BranchContext::class)->clear();
        Schema::dropIfExists('scoped_test_records');
    }
});

it('allows only Owner and General Manager to switch branches or enter Consolidated mode', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $kof = Branch::query()->where('code', 'KOF')->firstOrFail();

    Role::findOrCreate('Owner', 'web');
    Role::findOrCreate('General Manager', 'web');
    Role::findOrCreate('Cashier', 'web');

    $owner = User::factory()->create();
    $owner->assignRole('Owner');
    $owner->branches()->attach($sha->id, ['is_default' => true]);

    $cashier = User::factory()->create();
    $cashier->assignRole('Cashier');
    $cashier->branches()->attach($sha->id, ['is_default' => true]);

    $context = app(BranchContext::class);

    $context->switchToBranch($owner, $kof->id);
    expect($context->currentBranchId())->toBe($kof->id);

    $context->switchToConsolidated($owner);
    expect($context->isConsolidated())->toBeTrue();

    expect(fn () => $context->switchToConsolidated($cashier))
        ->toThrow(AuthorizationException::class);

    expect(fn () => $context->switchToBranch($cashier, $kof->id))
        ->toThrow(AuthorizationException::class);

    // Top-bar switcher renders dropdown for Owner and read-only badge for Cashier
    $this->actingAs($owner)
        ->post(route('core.branch-context.switch'), ['branch_id' => 'consolidated'])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get('/admin')
        ->assertOk()
        ->assertSee('Consolidated (Read-Only)')
        ->assertSee('Read-Only');

    $this->actingAs($cashier)
        ->withSession([])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Shashemene (SHA)')
        ->assertDontSee('Consolidated (Read-Only)');
});

it('enforces idle session timeout and discovers BranchResource and UserResource in Filament', function (): void {
    $panel = Filament::getPanel('admin');

    expect($panel->getResources())
        ->toContain(BranchResource::class)
        ->toContain(UserResource::class);

    config()->set('core.session_timeout_minutes', 15);
    $user = User::factory()->create();

    $expiredTimestamp = CarbonImmutable::now()->subMinutes(20)->getTimestamp();

    $this->actingAs($user)
        ->withSession([ApplyBranchAndSessionPolicy::SESSION_LAST_ACTIVITY_KEY => $expiredTimestamp])
        ->get('/admin')
        ->assertRedirect('/admin/login');
});
