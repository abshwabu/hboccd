<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $transfer_no
 * @property string $type
 * @property int $from_branch_id
 * @property int $to_branch_id
 * @property int $from_location_id
 * @property int $to_location_id
 * @property string $status
 * @property int|null $created_by
 * @property int|null $dispatched_by
 * @property CarbonInterface|null $dispatched_at
 * @property int|null $received_by
 * @property CarbonInterface|null $received_at
 * @property string|null $notes
 * @property-read Collection<int, StockTransferLine> $lines
 */
class StockTransfer extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_LOCATION = 'location';

    public const string TYPE_BRANCH = 'branch';

    public const string TYPE_VAN_TOPUP = 'van_topup';

    public const string TYPE_VAN_RETURN = 'van_return';

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_IN_TRANSIT = 'in_transit';

    public const string STATUS_RECEIVED = 'received';

    public const string STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_LOCATION,
        self::TYPE_BRANCH,
        self::TYPE_VAN_TOPUP,
        self::TYPE_VAN_RETURN,
    ];

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_IN_TRANSIT,
        self::STATUS_RECEIVED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'stock_transfers';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'branch_id',
        'transfer_no',
        'type',
        'from_branch_id',
        'to_branch_id',
        'from_location_id',
        'to_location_id',
        'status',
        'created_by',
        'dispatched_by',
        'dispatched_at',
        'received_by',
        'received_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $transfer): void {
            if (! in_array($transfer->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid transfer type [{$transfer->type}].");
            }

            if (! in_array($transfer->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid transfer status [{$transfer->status}].");
            }
        });
    }

    /**
     * @return HasMany<StockTransferLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id')->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id')->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isInterbranch(): bool
    {
        return $this->type === self::TYPE_BRANCH || $this->from_branch_id !== $this->to_branch_id;
    }
}
