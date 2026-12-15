<?php

namespace App\Modules\Fleet\Contracts;

use App\Models\User;
use App\Modules\Fleet\Models\FuelLog;
use App\Modules\Fleet\Models\Vehicle;

interface FuelAndOdometerServiceContract
{
    /**
     * @param  array{date: string, litres: string, unit_price: string, odometer_km: int, station: string, receipt_photo?: ?string, trip_id?: ?int}  $data
     */
    public function recordFuelLog(Vehicle $vehicle, array $data, User $actor): FuelLog;

    public function recordTripOdometerOut(int $tripId, int $odometerOut): void;

    /**
     * @return array{distance_km: int, inconsistent: bool}
     */
    public function recordTripOdometerIn(int $tripId, int $odometerIn): array;
}
