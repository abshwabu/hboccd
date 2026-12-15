<?php

namespace App\Modules\Fleet\Services;

use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class FleetVehicleService implements FleetVehicleServiceContract
{
    public function __construct(
        private readonly OperatorLicenceCheck $licences,
        private readonly SettingsContract $settings,
    ) {}

    public function backfillVehicleLinks(int $branchId): int
    {
        $vehicles = Vehicle::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->pluck('id', 'plate')
            ->all();

        $updated = 0;
        foreach ($vehicles as $plate => $vehicleId) {
            $updated += DB::table('dispatch_sheets')
                ->where('branch_id', $branchId)
                ->where('vehicle', $plate)
                ->whereNull('vehicle_id')
                ->update(['vehicle_id' => (int) $vehicleId]);

            $updated += DB::table('trips')
                ->where('branch_id', $branchId)
                ->where('vehicle', $plate)
                ->whereNull('vehicle_id')
                ->update(['vehicle_id' => (int) $vehicleId]);
        }

        return $updated;
    }

    public function checkDispatchEligibility(
        Vehicle $vehicle,
        ?int $driverUserId = null,
        ?CarbonInterface $asOf = null,
    ): array {
        $now = $asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa');
        $today = $now->toDateString();

        $blockedReasons = [];
        $warningReasons = [];

        if (in_array($vehicle->status, [Vehicle::STATUS_MAINTENANCE, Vehicle::STATUS_RETIRED], true)) {
            $blockedReasons[] = "Vehicle {$vehicle->plate} is currently [{$vehicle->status}] and cannot be dispatched.";
        }

        if ($driverUserId !== null && ! $this->licences->hasValidLicence($driverUserId, 'driving', $now)) {
            $blockedReasons[] = "Assigned driver (user #{$driverUserId}) does not hold a valid, unexpired driving licence in HR.";
        }

        $enforcement = (string) ($this->settings->get('fleet_expiry_enforcement', $vehicle->branch_id) ?? 'block');

        if ($vehicle->insurance_expires_on !== null && $vehicle->insurance_expires_on->toDateString() < $today) {
            $msg = "Vehicle {$vehicle->plate} insurance expired on {$vehicle->insurance_expires_on->toDateString()}.";
            if ($enforcement === 'warn') {
                $warningReasons[] = $msg;
            } else {
                $blockedReasons[] = $msg;
            }
        }

        if ($vehicle->roadworthiness_expires_on !== null && $vehicle->roadworthiness_expires_on->toDateString() < $today) {
            $msg = "Vehicle {$vehicle->plate} roadworthiness inspection expired on {$vehicle->roadworthiness_expires_on->toDateString()}.";
            if ($enforcement === 'warn') {
                $warningReasons[] = $msg;
            } else {
                $blockedReasons[] = $msg;
            }
        }

        if ($blockedReasons !== []) {
            return ['eligible' => false, 'status' => 'blocked', 'reasons' => array_merge($blockedReasons, $warningReasons)];
        }

        if ($warningReasons !== []) {
            return ['eligible' => true, 'status' => 'warning', 'reasons' => $warningReasons];
        }

        return ['eligible' => true, 'status' => 'ok', 'reasons' => []];
    }

    public function expiringDocumentAlerts(int $branchId, ?CarbonInterface $asOf = null): array
    {
        $today = ($asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa'))->startOfDay();
        $vehicles = Vehicle::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('status', '!=', Vehicle::STATUS_RETIRED)
            ->get();

        $alerts = [];
        foreach ($vehicles as $v) {
            foreach (['insurance' => $v->insurance_expires_on, 'roadworthiness' => $v->roadworthiness_expires_on] as $doc => $exp) {
                if ($exp === null) {
                    continue;
                }
                $daysRemaining = (int) $today->diffInDays($exp->startOfDay(), false);
                if ($daysRemaining > 30) {
                    continue;
                }

                $threshold = match (true) {
                    $daysRemaining <= 7 => 7,
                    $daysRemaining <= 14 => 14,
                    default => 30,
                };

                $alerts[] = [
                    'vehicle_id' => $v->id,
                    'plate' => $v->plate,
                    'document' => $doc,
                    'expires_on' => $exp->toDateString(),
                    'days_remaining' => $daysRemaining,
                    'threshold_days' => $threshold,
                ];
            }
        }

        return $alerts;
    }
}
