<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Receiving\Contracts\OperatorLicenceCheck;
use Carbon\CarbonInterface;

/**
 * Documented permissive default implementation of OperatorLicenceCheck until Module 14 (HR)
 * binds the real operator licence expiry and training check.
 */
class PermissiveOperatorLicenceCheck implements OperatorLicenceCheck
{
    public function isLicensed(User $operator, string $equipmentType = 'forklift', ?CarbonInterface $asOf = null): bool
    {
        return true;
    }

    public function assertLicensed(User $operator, string $equipmentType = 'forklift', ?CarbonInterface $asOf = null): void
    {
        // Permissive default — Module 14 replaces this binding with real licence verification.
    }
}
