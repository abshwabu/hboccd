<?php

namespace App\Modules\Van\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $trip_no
 * @property int $branch_id
 * @property string $trip_type
 * @property string $vehicle
 * @property int $salesman_id
 * @property int|null $route_id
 * @property CarbonImmutable $trip_date
 * @property string $status
 * @property int|null $dispatch_sheet_id
 * @property int|null $created_by
 * @property string|null $notes
 * @property-read User $salesman
 * @property-read Collection<int, TripLoadLine> $loadLines
 * @property-read Collection<int, TripEmptiesLine> $emptiesLines
 * @property-read Collection<int, TripBreakage> $breakages
 * @property-read Collection<int, TripExpense> $expenses
 * @property-read Collection<int, TripIncident> $incidents
 * @property-read Collection<int, CreditSaleDeclaration> $creditDeclarations
 * @property-read Collection<int, DeliveryOrder> $deliveryOrders
 * @property-read TripSettlement|null $settlement
 */
class Trip extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_VAN = 'van';

    public const string TYPE_DELIVERY = 'delivery';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_VAN,
        self::TYPE_DELIVERY,
    ];

    public const string STATUS_REQUESTED = 'requested';

    public const string STATUS_LOADED = 'loaded';

    public const string STATUS_RELEASED = 'released';

    public const string STATUS_ON_ROUTE = 'on_route';

    public const string STATUS_RETURNED = 'returned';

    public const string STATUS_COUNTED = 'counted';

    public const string STATUS_SETTLED = 'settled';

    public const string STATUS_SIGNED = 'signed';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_LOADED,
        self::STATUS_RELEASED,
        self::STATUS_ON_ROUTE,
        self::STATUS_RETURNED,
        self::STATUS_COUNTED,
        self::STATUS_SETTLED,
        self::STATUS_SIGNED,
    ];

    protected $table = 'trips';

    protected $fillable = [
        'trip_no',
        'branch_id',
        'trip_type',
        'vehicle',
        'salesman_id',
        'route_id',
        'trip_date',
        'status',
        'dispatch_sheet_id',
        'created_by',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $trip): void {
            if (! in_array($trip->trip_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid trip_type [{$trip->trip_type}].");
            }
            if (! in_array($trip->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid trip status [{$trip->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trip_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesman_id');
    }

    /**
     * @return HasMany<TripLoadLine, $this>
     */
    public function loadLines(): HasMany
    {
        return $this->hasMany(TripLoadLine::class, 'trip_id');
    }

    /**
     * @return HasMany<TripEmptiesLine, $this>
     */
    public function emptiesLines(): HasMany
    {
        return $this->hasMany(TripEmptiesLine::class, 'trip_id');
    }

    /**
     * @return HasMany<TripBreakage, $this>
     */
    public function breakages(): HasMany
    {
        return $this->hasMany(TripBreakage::class, 'trip_id');
    }

    /**
     * @return HasMany<TripExpense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(TripExpense::class, 'trip_id');
    }

    /**
     * @return HasMany<TripIncident, $this>
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(TripIncident::class, 'trip_id');
    }

    /**
     * @return HasMany<CreditSaleDeclaration, $this>
     */
    public function creditDeclarations(): HasMany
    {
        return $this->hasMany(CreditSaleDeclaration::class, 'trip_id');
    }

    /**
     * @return HasMany<DeliveryOrder, $this>
     */
    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class, 'trip_id');
    }

    /**
     * @return HasOne<TripSettlement, $this>
     */
    public function settlement(): HasOne
    {
        return $this->hasOne(TripSettlement::class, 'trip_id');
    }

    public function printTemplate(): string
    {
        return 'van.trip-sheet';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        $this->loadMissing(['loadLines', 'emptiesLines']);

        return [
            'trip_no' => $this->trip_no,
            'trip_type' => $this->trip_type,
            'vehicle' => $this->vehicle,
            'trip_date' => $this->trip_date->toDateString(),
            'status' => $this->status,
            'load_lines' => $this->loadLines->toArray(),
            'empties_lines' => $this->emptiesLines->toArray(),
        ];
    }
}
