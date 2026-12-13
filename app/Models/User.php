<?php

namespace App\Models;

use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\RoleAssignment;
use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $username
 * @property string|null $phone
 * @property string $email
 * @property string $password
 * @property bool $is_active
 * @property CarbonImmutable|null $last_login_at
 * @property int|null $employee_id
 * @property int $failed_login_attempts
 * @property CarbonImmutable|null $locked_until
 * @property string|null $two_factor_secret
 * @property CarbonImmutable|null $two_factor_confirmed_at
 */
#[Fillable([
    'name',
    'username',
    'phone',
    'email',
    'password',
    'is_active',
    'last_login_at',
    'employee_id',
    'failed_login_attempts',
    'locked_until',
    'two_factor_secret',
    'two_factor_confirmed_at',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return ['password', 'remember_token', 'two_factor_secret', 'updated_at'];
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'failed_login_attempts' => 0,
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user')
            ->withPivot('is_default')
            ->withTimestamps();
    }

    public function defaultBranch(): ?Branch
    {
        /** @var Branch|null $default */
        $default = $this->branches()
            ->where('branches.is_active', true)
            ->orderByDesc('branch_user.is_default')
            ->orderBy('branches.id')
            ->first();

        return $default;
    }

    /**
     * @return HasMany<RoleAssignment, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public function canSwitchBranches(): bool
    {
        /** @var list<string> $roles */
        $roles = config('core.branch_switcher_roles', ['Owner/General Manager', 'Owner', 'General Manager']);

        if (app()->bound(AccessServiceContract::class) && app(AccessServiceContract::class)->hasRole($this, $roles)) {
            return true;
        }

        return $this->hasAnyRole($roles);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null
            && $this->two_factor_secret !== ''
            && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'immutable_datetime',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'immutable_datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'immutable_datetime',
        ];
    }
}
