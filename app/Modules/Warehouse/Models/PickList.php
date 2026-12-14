<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $pick_no
 * @property int $branch_id
 * @property string $source_type
 * @property int $source_id
 * @property string|null $truck_route_ref
 * @property string $status
 * @property int|null $picker_id
 * @property CarbonImmutable|null $picked_at
 * @property int|null $verifier_id
 * @property CarbonImmutable|null $verified_at
 * @property int|null $created_by
 * @property string|null $notes
 * @property-read Collection<int, PickLine> $lines
 * @property-read User|null $picker
 * @property-read User|null $verifier
 */
class PickList extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;

    public const string SOURCE_SALES_ORDER = 'sales_order';

    public const string SOURCE_VAN_LOAD = 'van_load';

    public const string SOURCE_STOCK_TRANSFER = 'stock_transfer';

    /** @var list<string> */
    public const array SOURCE_TYPES = [
        self::SOURCE_SALES_ORDER,
        self::SOURCE_VAN_LOAD,
        self::SOURCE_STOCK_TRANSFER,
    ];

    public const string STATUS_CREATED = 'created';

    public const string STATUS_PICKING = 'picking';

    public const string STATUS_PICKED = 'picked';

    public const string STATUS_VERIFIED = 'verified';

    public const string STATUS_LOADED = 'loaded';

    public const string STATUS_RELEASED = 'released';

    public const string STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_CREATED,
        self::STATUS_PICKING,
        self::STATUS_PICKED,
        self::STATUS_VERIFIED,
        self::STATUS_LOADED,
        self::STATUS_RELEASED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'pick_lists';

    protected $fillable = [
        'pick_no',
        'branch_id',
        'source_type',
        'source_id',
        'truck_route_ref',
        'status',
        'picker_id',
        'picked_at',
        'verifier_id',
        'verified_at',
        'created_by',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $list): void {
            if (! in_array($list->source_type, self::SOURCE_TYPES, true)) {
                throw new InvalidArgumentException("Invalid pick list source_type [{$list->source_type}].");
            }
            if (! in_array($list->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid pick list status [{$list->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'picked_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<PickLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PickLine::class, 'pick_list_id')->orderBy('location_path')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function picker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picker_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }

    public function printTemplate(): string
    {
        return 'warehouse.pick-list';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        $this->loadMissing('lines');

        return [
            'pick_no' => $this->pick_no,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'truck_route_ref' => $this->truck_route_ref,
            'status' => $this->status,
            'lines' => $this->lines->toArray(),
        ];
    }
}
