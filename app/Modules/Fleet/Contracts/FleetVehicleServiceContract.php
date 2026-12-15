<?php

namespace App\Modules\Fleet\Contracts;

use App\Modules\Fleet\Models\Vehicle;
use Carbon\CarbonInterface;

interface FleetVehicleServiceContract
{
    /**
     * Backfill vehicle_id on dispatch_sheets and trips matching vehicle plate strings.
     */
    public function backfillVehicleLinks(int $branchId): int;

    /**
     * Check whether a vehicle and optional driver are eligible for dispatch.
     *
     * @return array{eligible: bool, status: 'ok'|'warning'|'blocked', reasons: list<string>}
     */
    public function checkDispatchEligibility(
        Vehicle $vehicle,
        ?int $driverUserId = null,
        ?CarbonInterface $asOf = null,
    ): array;

    /**
     * Alerts at 30, 14, and 7 days before insurance and roadworthiness inspection expiry.
     *
     * @return list<array{vehicle_id: int, plate: string, document: string, expires_on: string, days_remaining: int, threshold_days: int}>
     */
    public function expiringDocumentAlerts(int $branchId, ?CarbonInterface $asOf = null): array;
}
