<?php

namespace App\Modules\Empties\Models;

use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Derived depot empties stock balance per returnable item, condition, and optional location.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $returnable_item_id
 * @property string $condition
 * @property int|null $location_id
 * @property int $qty
 */
class EmptiesStock extends Model
{
    use BelongsToBranch;

    protected $table = 'empties_stock';

    protected $fillable = [
        'branch_id',
        'returnable_item_id',
        'condition',
        'location_id',
        'qty',
    ];
}
