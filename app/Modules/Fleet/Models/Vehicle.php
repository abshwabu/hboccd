<?php

namespace App\Modules\Fleet\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $plate
 * @property string $type
 * @property string $make_model
 * @property int $branch_id
 * @property int $capacity_units
 * @property string $capacity_kg
 * @property string $weight_limit_kg
 * @property string $status
 * @property int|null $assigned_driver_id
 * @property CarbonImmutable|null $insurance_expires_on
 * @property CarbonImmutable|null $roadworthiness_expires_on
 * @property CarbonImmutable|null $last_service_on
 * @property int $odometer_km
 */
class Vehicle extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_IN_SERVICE = 'in_service';

    public const string STATUS_MAINTENANCE = 'maintenance';

    public const string STATUS_RETIRED = 'retired';

    protected $table = 'vehicles';

    protected $attributes = [
        'type' => 'van',
        'status' => self::STATUS_ACTIVE,
        'capacity_units' => 0,
        'capacity_kg' => '0.00',
        'weight_limit_kg' => '0.00',
        'odometer_km' => 0,
    ];

    protected $fillable = [
        'plate',
        'type',
        'make_model',
        'branch_id',
        'capacity_units',
        'capacity_kg',
        'weight_limit_kg',
        'status',
        'assigned_driver_id',
        'insurance_expires_on',
        'roadworthiness_expires_on',
        'last_service_on',
        'odometer_km',
    ];

    protected function casts(): array
    {
        return [
            'capacity_units' => 'integer',
            'capacity_kg' => 'decimal:2',
            'weight_limit_kg' => 'decimal:2',
            'insurance_expires_on' => 'immutable_date',
            'roadworthiness_expires_on' => 'immutable_date',
            'last_service_on' => 'immutable_date',
            'odometer_km' => 'integer',
        ];
    }
}
