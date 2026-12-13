<?php

namespace App\Modules\Core\Services;

use Illuminate\Validation\Rules\Password;

final class PasswordPolicy
{
    public const int MIN_LENGTH = 10;

    public static function rule(): Password
    {
        return Password::min(self::MIN_LENGTH)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols();
    }
}
