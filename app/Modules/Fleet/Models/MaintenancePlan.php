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
 * @property string $task
 * @property int|null $interval_km
 * @property int|null $interval_days
 * @property int|null $last_done_odometer
 * @property CarbonImmutable|null $last_done_on
 * @property int|null $next_due_km
 * @property CarbonImmutable|null $next_due_on
 * @property bool $is_active
 */
class MaintenancePlan extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'maintenance_plans';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'branch_id',
        'vehicle_id',
        'task',
        'interval_km',
        'interval_days',
        'last_done_odometer',
        'last_done_on',
        'next_due_km',
        'next_due_on',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'interval_km' => 'integer',
            'interval_days' => 'integer',
            'last_done_odometer' => 'integer',
            'last_done_on' => 'immutable_date',
            'next_due_km' => 'integer',
            'next_due_on' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }
}
