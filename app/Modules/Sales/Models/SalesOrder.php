<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $order_no
 * @property int $branch_id
 * @property int|null $queue_ticket_id
 * @property int|null $customer_id
 * @property string|null $walk_in_name
 * @property string|null $walk_in_id_number
 * @property string $status
 * @property string $channel
 * @property string $goods_pre_vat
 * @property string $vat_total
 * @property string $goods_incl_vat
 * @property bool $requires_large_order_approval
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $paid_at
 * @property list<array{product_id: int, batch_id: int, location_id: int, qty_units: int}>|null $reservation_allocations
 * @property int|null $created_by
 * @property string|null $notes
 * @property string|null $price_dispute_note
 * @property int|null $unconfirmed_bank_exception_by
 * @property string|null $unconfirmed_bank_exception_reason
 * @property int|null $credit_exception_by
 * @property string|null $credit_exception_reason
 * @property int|null $voided_by
 * @property int|null $void_approved_by
 * @property string|null $void_reason
 * @property CarbonImmutable|null $voided_at
 * @property-read Collection<int, SalesOrderLine> $lines
 * @property-read QueueTicket|null $queueTicket
 * @property-read User|null $creator
 * @property-read User|null $approver
 */
class SalesOrder extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ENTERED = 'entered';

    public const string STATUS_RESERVED = 'reserved';

    public const string STATUS_INVOICED = 'invoiced';

    public const string STATUS_PAID = 'paid';

    public const string STATUS_PICKED = 'picked';

    public const string STATUS_VERIFIED = 'verified';

    public const string STATUS_LOADED = 'loaded';

    public const string STATUS_RELEASED = 'released';

    public const string STATUS_CLOSED = 'closed';

    public const string STATUS_VOID = 'void';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_ENTERED,
        self::STATUS_RESERVED,
        self::STATUS_INVOICED,
        self::STATUS_PAID,
        self::STATUS_PICKED,
        self::STATUS_VERIFIED,
        self::STATUS_LOADED,
        self::STATUS_RELEASED,
        self::STATUS_CLOSED,
        self::STATUS_VOID,
    ];

    protected $table = 'sales_orders';

    protected $fillable = [
        'order_no',
        'branch_id',
        'queue_ticket_id',
        'customer_id',
        'walk_in_name',
        'walk_in_id_number',
        'status',
        'channel',
        'goods_pre_vat',
        'vat_total',
        'goods_incl_vat',
        'requires_large_order_approval',
        'approved_by',
        'approved_at',
        'paid_at',
        'reservation_allocations',
        'created_by',
        'notes',
        'price_dispute_note',
        'unconfirmed_bank_exception_by',
        'unconfirmed_bank_exception_reason',
        'credit_exception_by',
        'credit_exception_reason',
        'voided_by',
        'void_approved_by',
        'void_reason',
        'voided_at',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $order): void {
            if (! in_array($order->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid sales order status [{$order->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'goods_pre_vat' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'goods_incl_vat' => 'decimal:2',
            'requires_large_order_approval' => 'boolean',
            'approved_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'reservation_allocations' => 'array',
            'voided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SalesOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class, 'sales_order_id');
    }

    /**
     * @return BelongsTo<QueueTicket, $this>
     */
    public function queueTicket(): BelongsTo
    {
        return $this->belongsTo(QueueTicket::class, 'queue_ticket_id');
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
