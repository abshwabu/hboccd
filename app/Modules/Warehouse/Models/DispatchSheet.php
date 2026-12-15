<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $sheet_no
 * @property int $branch_id
 * @property int|null $pick_list_id
 * @property string $dispatch_type
 * @property string $vehicle_id
 * @property string $driver_or_salesman
 * @property int|null $driver_user_id
 * @property string|null $route
 * @property list<array<string, mixed>>|null $drops
 * @property string|null $seal_no
 * @property int|null $loaded_by
 * @property int|null $checker_id
 * @property list<array{product_id: int, batch_id: int, qty_units: int}>|null $opening_full_goods
 * @property list<array<string, mixed>>|null $empties_issued
 * @property bool $space_kept_for_returns
 * @property int|null $checklist_run_id
 * @property string $status
 * @property CarbonImmutable|null $dispatched_at
 * @property string|null $notes
 * @property-read PickList|null $pickList
 * @property-read User|null $loader
 * @property-read User|null $checker
 */
class DispatchSheet extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_VAN_LOAD = 'van_load';

    public const string TYPE_DELIVERY = 'delivery';

    public const string TYPE_DEPOT_PICKUP = 'depot_pickup';

    public const string TYPE_STOCK_TRANSFER = 'stock_transfer';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_VAN_LOAD,
        self::TYPE_DELIVERY,
        self::TYPE_DEPOT_PICKUP,
        self::TYPE_STOCK_TRANSFER,
    ];

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_LOADING = 'loading';

    public const string STATUS_SIGNED_OFF = 'signed_off';

    public const string STATUS_DISPATCHED = 'dispatched';

    public const string STATUS_CANCELLED = 'cancelled';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_LOADING,
        self::STATUS_SIGNED_OFF,
        self::STATUS_DISPATCHED,
        self::STATUS_CANCELLED,
    ];

    protected $table = 'dispatch_sheets';

    protected $fillable = [
        'sheet_no',
        'branch_id',
        'pick_list_id',
        'dispatch_type',
        'vehicle_id',
        'driver_or_salesman',
        'driver_user_id',
        'route',
        'drops',
        'seal_no',
        'loaded_by',
        'checker_id',
        'opening_full_goods',
        'empties_issued',
        'space_kept_for_returns',
        'checklist_run_id',
        'status',
        'dispatched_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $sheet): void {
            if (! in_array($sheet->dispatch_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid dispatch_type [{$sheet->dispatch_type}].");
            }
            if (! in_array($sheet->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid dispatch sheet status [{$sheet->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'drops' => 'array',
            'opening_full_goods' => 'array',
            'empties_issued' => 'array',
            'space_kept_for_returns' => 'boolean',
            'dispatched_at' => 'immutable_datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function loader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'loaded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checker_id');
    }

    public function printTemplate(): string
    {
        return 'warehouse.dispatch-sheet';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        return [
            'sheet_no' => $this->sheet_no,
            'dispatch_type' => $this->dispatch_type,
            'vehicle_id' => $this->vehicle_id,
            'driver_or_salesman' => $this->driver_or_salesman,
            'route' => $this->route,
            'drops' => $this->drops ?? [],
            'seal_no' => $this->seal_no,
            'opening_full_goods' => $this->opening_full_goods ?? [],
            'empties_issued' => $this->empties_issued ?? [],
            'space_kept_for_returns' => $this->space_kept_for_returns,
            'status' => $this->status,
            'dispatched_at' => $this->dispatched_at?->toIso8601String(),
        ];
    }
}
