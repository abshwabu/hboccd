<?php

namespace App\Modules\Receiving\Contracts;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Contract for verifying forklift / MHE operator licences before putaway or offloading.
 * Ships with PermissiveOperatorLicenceCheck until Module 14 (HR) binds the real licence check.
 */
interface OperatorLicenceCheck
{
    public function isLicensed(User $operator, string $equipmentType = 'forklift', ?CarbonInterface $asOf = null): bool;

    public function assertLicensed(User $operator, string $equipmentType = 'forklift', ?CarbonInterface $asOf = null): void;
}
