<?php

namespace App\Modules\Fleet\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $wo_no
 * @property int $branch_id
 * @property int $vehicle_id
 * @property int|null $maintenance_plan_id
 * @property string $type
 * @property string $description
 * @property int $opened_by
 * @property int|null $approved_by
 * @property string $status
 * @property string|null $vendor
 * @property string $labour_cost
 * @property string $parts_cost
 * @property string $total_cost
 * @property string $downtime_hours
 * @property CarbonImmutable|null $completed_at
 */
class WorkOrder extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_PREVENTIVE = 'preventive';

    public const string TYPE_CORRECTIVE = 'corrective';

    public const string STATUS_REQUESTED = 'requested';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_IN_PROGRESS = 'in_progress';

    public const string STATUS_DONE = 'done';

    protected $table = 'work_orders';

    protected $attributes = [
        'status' => self::STATUS_REQUESTED,
        'labour_cost' => '0.00',
        'parts_cost' => '0.00',
        'total_cost' => '0.00',
        'downtime_hours' => '0.00',
    ];

    protected $fillable = [
        'wo_no',
        'branch_id',
        'vehicle_id',
        'maintenance_plan_id',
        'type',
        'description',
        'opened_by',
        'approved_by',
        'status',
        'vendor',
        'labour_cost',
        'parts_cost',
        'total_cost',
        'downtime_hours',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'labour_cost' => 'decimal:2',
            'parts_cost' => 'decimal:2',
            'total_cost' => 'decimal:2',
            'downtime_hours' => 'decimal:2',
            'completed_at' => 'immutable_datetime',
        ];
    }
}
