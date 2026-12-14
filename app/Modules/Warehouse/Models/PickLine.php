<?php

namespace App\Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $pick_list_id
 * @property int $product_id
 * @property int $batch_id
 * @property int $location_id
 * @property string|null $location_path
 * @property int $qty_units
 * @property int|null $picked_units
 * @property string|null $short_reason
 * @property int $drop_sequence
 * @property int|null $verified_units
 * @property string|null $notes
 * @property-read PickList $pickList
 * @property-read Batch $batch
 * @property-read Location $location
 */
class PickLine extends Model
{
    public const string SHORT_STOCK_OUT = 'S';

    public const string SHORT_DAMAGED = 'D';

    public const string SHORT_LOST = 'L';

    public const string SHORT_OTHER = 'O';

    /** @var list<string> */
    public const array SHORT_REASONS = [
        self::SHORT_STOCK_OUT,
        self::SHORT_DAMAGED,
        self::SHORT_LOST,
        self::SHORT_OTHER,
    ];

    protected $table = 'pick_lines';

    protected $fillable = [
        'pick_list_id',
        'product_id',
        'batch_id',
        'location_id',
        'location_path',
        'qty_units',
        'picked_units',
        'short_reason',
        'drop_sequence',
        'verified_units',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $line): void {
            if ($line->short_reason !== null && ! in_array($line->short_reason, self::SHORT_REASONS, true)) {
                throw new InvalidArgumentException("Invalid short_reason [{$line->short_reason}]. Must be S, D, L, or O.");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_units' => 'integer',
            'picked_units' => 'integer',
            'drop_sequence' => 'integer',
            'verified_units' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PickList, $this>
     */
    public function pickList(): BelongsTo
    {
        return $this->belongsTo(PickList::class, 'pick_list_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
}
