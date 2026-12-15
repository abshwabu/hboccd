<?php

namespace App\Modules\Hr\Models;

use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employee_id
 * @property int $leave_type_id
 * @property int $year
 * @property string $entitled_days
 * @property string $used_days
 * @property string $carried_over_days
 */
class LeaveBalance extends Model
{
    use BelongsToBranch;

    protected $table = 'leave_balances';

    protected $attributes = [
        'entitled_days' => '0.00',
        'used_days' => '0.00',
        'carried_over_days' => '0.00',
    ];

    protected $fillable = [
        'branch_id',
        'employee_id',
        'leave_type_id',
        'year',
        'entitled_days',
        'used_days',
        'carried_over_days',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'entitled_days' => 'decimal:2',
            'used_days' => 'decimal:2',
            'carried_over_days' => 'decimal:2',
        ];
    }
}
