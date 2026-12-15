<?php

namespace App\Modules\Van\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $trip_id
 * @property int $returnable_item_id
 * @property int $opening_qty
 * @property int|null $counted_qty
 * @property string $condition
 * @property-read Trip $trip
 */
class TripEmptiesLine extends Model
{
    public const string CONDITION_GOOD = 'good';

    public const string CONDITION_DAMAGED = 'damaged';

    public const string CONDITION_FOREIGN = 'foreign';

    public const string CONDITION_BROKEN = 'broken';

    /** @var list<string> */
    public const array CONDITIONS = [
        self::CONDITION_GOOD,
        self::CONDITION_DAMAGED,
        self::CONDITION_FOREIGN,
        self::CONDITION_BROKEN,
    ];

    protected $table = 'trip_empties_lines';

    protected $fillable = [
        'trip_id',
        'returnable_item_id',
        'opening_qty',
        'counted_qty',
        'condition',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $line): void {
            if (! in_array($line->condition, self::CONDITIONS, true)) {
                throw new InvalidArgumentException("Invalid trip empties condition [{$line->condition}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_qty' => 'integer',
            'counted_qty' => 'integer',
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
