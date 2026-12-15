<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Receiving\DTOs\ChecklistStatusDTO;

/**
 * Pre-trip vehicle inspection gate (Module 10 ships the default checklist gate;
 * Module 15 enriches it with fleet maintenance/compliance data).
 */
interface VehicleInspectionGate
{
    /**
     * Record pre-trip inspection answers (tyres, lights, brakes, tarp, fuel, cleanliness).
     *
     * @param  array<string, bool>  $answers
     */
    public function inspect(
        int $branchId,
        int $dispatchSheetId,
        array $answers,
        User $inspector,
    ): ChecklistStatusDTO;

    /**
     * Assert that the pre-trip inspection passed; throws DomainException if missing or failed.
     */
    public function assertPassed(int $dispatchSheetId): void;
}
