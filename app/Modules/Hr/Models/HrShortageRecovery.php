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
 * @property int|null $van_shortage_recovery_id
 * @property string $amount
 * @property string $status
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $deducted_in_payroll_run_id
 */
class HrShortageRecovery extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_DEDUCTED = 'deducted';

    protected $table = 'hr_shortage_recoveries';

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'branch_id',
        'employee_id',
        'van_shortage_recovery_id',
        'amount',
        'status',
        'approved_by',
        'approved_at',
        'deducted_in_payroll_run_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
