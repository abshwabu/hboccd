<?php

namespace App\Modules\Fleet\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $vehicle_id
 * @property CarbonImmutable $date
 * @property string $litres
 * @property string $unit_price
 * @property string $total
 * @property int $odometer_km
 * @property string $station
 * @property string|null $receipt_photo
 * @property int|null $trip_id
 * @property int $entered_by
 * @property string|null $km_per_litre
 * @property bool $odometer_flag
 * @property bool $abnormal_economy_flag
 * @property string|null $flag_notes
 */
class FuelLog extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'fuel_logs';

    protected $attributes = [
        'odometer_flag' => false,
        'abnormal_economy_flag' => false,
    ];

    protected $fillable = [
        'branch_id',
        'vehicle_id',
        'date',
        'litres',
        'unit_price',
        'total',
        'odometer_km',
        'station',
        'receipt_photo',
        'trip_id',
        'entered_by',
        'km_per_litre',
        'odometer_flag',
        'abnormal_economy_flag',
        'flag_notes',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'litres' => 'decimal:2',
            'unit_price' => 'decimal:4',
            'total' => 'decimal:2',
            'odometer_km' => 'integer',
            'km_per_litre' => 'decimal:2',
            'odometer_flag' => 'boolean',
            'abnormal_economy_flag' => 'boolean',
        ];
    }
}
