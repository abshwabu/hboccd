<?php

namespace App\Modules\Hr\Models;

use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employee_id
 * @property int $shift_id
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 */
class ShiftAssignment extends Model
{
    use BelongsToBranch;

    protected $table = 'shift_assignments';

    protected $fillable = [
        'branch_id',
        'employee_id',
        'shift_id',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }
}
