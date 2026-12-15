<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property string $transfer_type
 * @property int|null $target_trip_id
 * @property int|null $stock_transfer_id
 * @property list<array{product_id: int, qty_units: int}> $lines
 * @property int $issued_by
 * @property CarbonImmutable|null $received_at
 * @property string|null $notes
 * @property-read Trip $trip
 */
class TripTransfer extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_VAN_TOPUP = 'van_topup';

    public const string TYPE_MIDDAY_RETURN = 'midday_return';

    public const string TYPE_BACKUP_VAN = 'backup_van_transfer';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_VAN_TOPUP,
        self::TYPE_MIDDAY_RETURN,
        self::TYPE_BACKUP_VAN,
    ];

    protected $table = 'trip_transfers';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'transfer_type',
        'target_trip_id',
        'stock_transfer_id',
        'lines',
        'issued_by',
        'received_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $t): void {
            if (! in_array($t->transfer_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid trip transfer_type [{$t->transfer_type}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'received_at' => 'immutable_datetime',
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
