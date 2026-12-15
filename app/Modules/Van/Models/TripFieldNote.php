<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Captures field price disputes, lost sales (out of stock), and optional future outlet visits
 * without touching settlement formulas.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property string $note_type
 * @property int|null $customer_id
 * @property int|null $product_id
 * @property int|null $qty_lost_cases
 * @property string $notes
 * @property int $recorded_by
 * @property CarbonImmutable $recorded_at
 * @property-read Trip $trip
 */
class TripFieldNote extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_PRICE_DISPUTE = 'price_dispute';

    public const string TYPE_LOST_SALE = 'lost_sale';

    public const string TYPE_OUTLET_VISIT = 'outlet_visit';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_PRICE_DISPUTE,
        self::TYPE_LOST_SALE,
        self::TYPE_OUTLET_VISIT,
    ];

    protected $table = 'trip_field_notes';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'note_type',
        'customer_id',
        'product_id',
        'qty_lost_cases',
        'notes',
        'recorded_by',
        'recorded_at',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $n): void {
            if (! in_array($n->note_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid trip field note_type [{$n->note_type}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_lost_cases' => 'integer',
            'recorded_at' => 'immutable_datetime',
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
