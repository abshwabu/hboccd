<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property int $customer_id
 * @property list<array<string, mixed>> $lines
 * @property int|null $sales_order_id
 * @property int|null $sales_invoice_id
 * @property int $drop_sequence
 * @property string $status
 * @property string|null $notes
 * @property-read Trip $trip
 */
class DeliveryOrder extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_PLANNED = 'planned';

    public const string STATUS_DELIVERED = 'delivered';

    public const string STATUS_FAILED = 'failed';

    public const string STATUS_RETURNED = 'returned';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_PLANNED,
        self::STATUS_DELIVERED,
        self::STATUS_FAILED,
        self::STATUS_RETURNED,
    ];

    protected $table = 'delivery_orders';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'customer_id',
        'lines',
        'sales_order_id',
        'sales_invoice_id',
        'drop_sequence',
        'status',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $order): void {
            if (! in_array($order->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid delivery order status [{$order->status}].");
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
            'drop_sequence' => 'integer',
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
