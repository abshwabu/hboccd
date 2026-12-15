<?php

namespace App\Modules\Hr\Contracts;

use Carbon\CarbonInterface;

/**
 * Operator & driver licence verification contract used by Module 06 (forklift) and Module 15 (drivers).
 */
interface OperatorLicenceCheck
{
    public function hasValidLicence(int $userId, string $type, ?CarbonInterface $asOf = null): bool;

    public function assertValidLicence(int $userId, string $type, ?CarbonInterface $asOf = null): void;

    /**
     * @return list<array{licence_id: int, employee_id: int, employee_no: string, full_name: string, type: string, number: string, expires_on: string}>
     */
    public function expiringLicences(int $branchId, int $withinDays = 30, ?CarbonInterface $asOf = null): array;
}
