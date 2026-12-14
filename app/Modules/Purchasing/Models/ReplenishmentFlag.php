<?php

namespace App\Modules\Purchasing\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property bool $is_urgent
 * @property int $urgent_cases
 * @property string|null $note
 * @property int|null $flagged_by
 */
class ReplenishmentFlag extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'replenishment_flags';

    protected $fillable = [
        'branch_id',
        'product_id',
        'is_urgent',
        'urgent_cases',
        'note',
        'flagged_by',
    ];

    protected function casts(): array
    {
        return [
            'is_urgent' => 'boolean',
            'urgent_cases' => 'integer',
        ];
    }
}
