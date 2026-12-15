<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property int $product_id
 * @property int $qty
 * @property string $reason
 * @property string|null $photo
 * @property int|null $recorded_by
 * @property-read Trip $trip
 */
class TripBreakage extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'trip_breakages';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'product_id',
        'qty',
        'reason',
        'photo',
        'recorded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }
}
