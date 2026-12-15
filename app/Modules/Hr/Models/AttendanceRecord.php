<?php

namespace App\Modules\Hr\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employee_id
 * @property CarbonImmutable $date
 * @property string $status
 * @property string $hours
 * @property string $source
 * @property int|null $recorded_by
 * @property string|null $notes
 */
class AttendanceRecord extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_PRESENT = 'present';

    public const string STATUS_ABSENT = 'absent';

    public const string STATUS_LATE = 'late';

    public const string STATUS_LEAVE = 'leave';

    public const string STATUS_HOLIDAY = 'holiday';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_PRESENT,
        self::STATUS_ABSENT,
        self::STATUS_LATE,
        self::STATUS_LEAVE,
        self::STATUS_HOLIDAY,
    ];

    protected $table = 'attendance_records';

    protected $attributes = [
        'hours' => '8.00',
        'source' => 'manual',
    ];

    protected $fillable = [
        'branch_id',
        'employee_id',
        'date',
        'status',
        'hours',
        'source',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'hours' => 'decimal:2',
        ];
    }
}
