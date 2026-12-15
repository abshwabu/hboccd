<?php

namespace App\Modules\Hr\Models;

use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property string $start_time
 * @property string $end_time
 * @property bool $is_active
 */
class Shift extends Model
{
    use BelongsToBranch;

    protected $table = 'shifts';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'branch_id',
        'name',
        'start_time',
        'end_time',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
