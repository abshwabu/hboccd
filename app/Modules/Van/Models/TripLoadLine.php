<?php

namespace App\Modules\Van\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $trip_id
 * @property int $product_id
 * @property int $opening_units
 * @property int $topup_units
 * @property int $midday_return_units
 * @property int $breakage_units
 * @property int|null $counted_on_return_units
 * @property-read Trip $trip
 */
class TripLoadLine extends Model
{
    protected $table = 'trip_load_lines';

    protected $fillable = [
        'trip_id',
        'product_id',
        'opening_units',
        'topup_units',
        'midday_return_units',
        'breakage_units',
        'counted_on_return_units',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_units' => 'integer',
            'topup_units' => 'integer',
            'midday_return_units' => 'integer',
            'breakage_units' => 'integer',
            'counted_on_return_units' => 'integer',
        ];
    }

    /**
     * Decision D13: derived sold quantity = opening + topups - midday returns - breakage - return count.
     */
    public function derivedSoldUnits(): int
    {
        return $this->opening_units
            + $this->topup_units
            - $this->midday_return_units
            - $this->breakage_units
            - ($this->counted_on_return_units ?? 0);
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }
}
