<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public const int MAX_FAILED_ATTEMPTS = 5;

    public const int LOCKOUT_MINUTES = 15;

    public function __construct(private readonly TotpService $totp) {}

    /**
     * Authenticate a user by username, phone, or email with lockout and optional TOTP verification.
     *
     * @throws ValidationException
     */
    public function attemptLogin(string $identifier, string $password, ?string $totpCode = null, string $errorField = 'identifier'): User
    {
        $normalized = trim($identifier);

        /** @var User|null $user */
        $user = User::query()
            ->where('username', $normalized)
            ->orWhere('phone', $normalized)
            ->orWhere('email', $normalized)
            ->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                $errorField => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                $errorField => ['This account is inactive. Contact an administrator.'],
            ]);
        }

        if ($user->isLocked()) {
            $minutes = max(1, (int) ceil(CarbonImmutable::now()->diffInSeconds($user->locked_until) / 60));

            throw ValidationException::withMessages([
                $errorField => ["Account is locked due to failed sign-in attempts. Try again in {$minutes} minute(s)."],
            ]);
        }

        if (! Hash::check($password, $user->password)) {
            $this->recordFailedAttempt($user);

            throw ValidationException::withMessages([
                $errorField => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->hasTwoFactorEnabled()) {
            $secret = (string) $user->two_factor_secret;
            if ($totpCode === null || ! $this->totp->verify($secret, $totpCode)) {
                throw ValidationException::withMessages([
                    'totp_code' => ['A valid two-factor authentication code is required.'],
                ]);
            }
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $user;
    }

    private function recordFailedAttempt(User $user): void
    {
        $maxAttempts = (int) config('core.max_failed_login_attempts', self::MAX_FAILED_ATTEMPTS);
        $lockoutMinutes = (int) config('core.lockout_minutes', self::LOCKOUT_MINUTES);

        $attempts = $user->failed_login_attempts + 1;
        $lockedUntil = $attempts >= $maxAttempts
            ? CarbonImmutable::now('Africa/Addis_Ababa')->addMinutes($lockoutMinutes)
            : null;

        $user->forceFill([
            'failed_login_attempts' => $attempts,
            'locked_until' => $lockedUntil,
        ])->save();
    }
}
