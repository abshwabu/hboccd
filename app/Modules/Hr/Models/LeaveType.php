<?php

namespace App\Modules\Hr\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property bool $paid
 * @property int $annual_days
 * @property int $max_carry_over_days
 * @property bool $is_active
 */
class LeaveType extends Model
{
    protected $table = 'leave_types';

    protected $attributes = [
        'paid' => true,
        'annual_days' => 16,
        'max_carry_over_days' => 0,
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'paid',
        'annual_days',
        'max_carry_over_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'paid' => 'boolean',
            'annual_days' => 'integer',
            'max_carry_over_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
