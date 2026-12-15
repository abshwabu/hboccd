<?php

namespace App\Modules\Fleet\Services;

use App\Models\User;
use App\Modules\Fleet\Contracts\FuelAndOdometerServiceContract;
use App\Modules\Fleet\Models\FuelLog;
use App\Modules\Fleet\Models\Vehicle;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class FuelAndOdometerService implements FuelAndOdometerServiceContract
{
    public function recordFuelLog(Vehicle $vehicle, array $data, User $actor): FuelLog
    {
        $litres = Rounding::money($data['litres']);
        $unitPrice = Rounding::unitPrice($data['unit_price']);
        $total = Rounding::money($litres->multipliedBy($unitPrice));
        $odo = (int) $data['odometer_km'];

        return DB::transaction(function () use ($vehicle, $data, $actor, $litres, $unitPrice, $total, $odo): FuelLog {
            $vehicle->refresh();

            $prevLog = FuelLog::withoutGlobalScopes()
                ->where('vehicle_id', $vehicle->id)
                ->orderByDesc('id')
                ->first();

            $prevOdo = $prevLog !== null ? max($vehicle->odometer_km, $prevLog->odometer_km) : $vehicle->odometer_km;
            $odometerFlag = false;
            $abnormalFlag = false;
            $notes = [];
            $kmPerLitre = null;

            if ($odo < $prevOdo) {
                $odometerFlag = true;
                $notes[] = "Inconsistent odometer: entered {$odo} km < previous {$prevOdo} km.";
            } elseif ($odo > $prevOdo && $litres->compareTo(BigDecimal::zero()) > 0) {
                $dist = BigDecimal::of((string) ($odo - $prevOdo));
                $kpl = $dist->dividedBy($litres, 2, RoundingMode::HalfUp);
                $kmPerLitre = (string) $kpl;

                // Compare against rolling average of last 5 valid fuel logs
                $recent = FuelLog::withoutGlobalScopes()
                    ->where('vehicle_id', $vehicle->id)
                    ->whereNotNull('km_per_litre')
                    ->where('odometer_flag', false)
                    ->orderByDesc('id')
                    ->limit(5)
                    ->pluck('km_per_litre')
                    ->all();

                if (count($recent) >= 2) {
                    $sum = BigDecimal::of('0.00');
                    foreach ($recent as $r) {
                        $sum = $sum->plus(BigDecimal::of((string) $r));
                    }
                    $avg = $sum->dividedBy(count($recent), 4, RoundingMode::HalfUp);
                    $low = $avg->multipliedBy('0.70');
                    $high = $avg->multipliedBy('1.30');

                    if ($kpl->isLessThan($low) || $kpl->isGreaterThan($high)) {
                        $abnormalFlag = true;
                        $notes[] = "Abnormal fuel economy: {$kpl} km/L vs rolling avg {$avg} km/L.";
                    }
                }
            }

            /** @var FuelLog $log */
            $log = FuelLog::withoutGlobalScopes()->create([
                'branch_id' => $vehicle->branch_id,
                'vehicle_id' => $vehicle->id,
                'date' => $data['date'],
                'litres' => (string) $litres,
                'unit_price' => (string) $unitPrice,
                'total' => (string) $total,
                'odometer_km' => $odo,
                'station' => $data['station'],
                'receipt_photo' => $data['receipt_photo'] ?? null,
                'trip_id' => $data['trip_id'] ?? null,
                'entered_by' => $actor->id,
                'km_per_litre' => $kmPerLitre,
                'odometer_flag' => $odometerFlag,
                'abnormal_economy_flag' => $abnormalFlag,
                'flag_notes' => $notes !== [] ? implode(' ', $notes) : null,
            ]);

            if ($odo > $vehicle->odometer_km) {
                $vehicle->forceFill(['odometer_km' => $odo])->save();
            }

            return $log;
        });
    }

    public function recordTripOdometerOut(int $tripId, int $odometerOut): void
    {
        DB::table('trips')
            ->where('id', $tripId)
            ->update(['odometer_out' => $odometerOut, 'updated_at' => now()]);
    }

    public function recordTripOdometerIn(int $tripId, int $odometerIn): array
    {
        $trip = DB::table('trips')->where('id', $tripId)->first(['id', 'vehicle_id', 'odometer_out']);
        $out = $trip !== null && $trip->odometer_out !== null ? (int) $trip->odometer_out : 0;
        $inconsistent = $out > 0 && $odometerIn < $out;
        $distance = $inconsistent ? 0 : max(0, $odometerIn - $out);

        DB::table('trips')
            ->where('id', $tripId)
            ->update([
                'odometer_in' => $odometerIn,
                'distance_km' => $distance,
                'updated_at' => now(),
            ]);

        if ($trip !== null && $trip->vehicle_id !== null && ! $inconsistent) {
            DB::table('vehicles')
                ->where('id', $trip->vehicle_id)
                ->where('odometer_km', '<', $odometerIn)
                ->update(['odometer_km' => $odometerIn, 'updated_at' => now()]);
        }

        return ['distance_km' => $distance, 'inconsistent' => $inconsistent];
    }
}
