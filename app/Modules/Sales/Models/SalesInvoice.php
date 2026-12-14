<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $invoice_no
 * @property int $branch_id
 * @property int|null $order_id
 * @property int|null $customer_id
 * @property string|null $walk_in_name
 * @property string|null $walk_in_id_number
 * @property string $channel
 * @property string|null $fs_number
 * @property string $status
 * @property string $goods_pre_vat
 * @property string $vat_total
 * @property string $goods_incl_vat
 * @property string $deposit_total
 * @property string $empties_credit_total
 * @property string $net_due
 * @property CarbonImmutable|null $due_date
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property CarbonImmutable|null $posted_at
 * @property int|null $reversed_by_id
 * @property int|null $reversal_of_id
 * @property int|null $void_requested_by
 * @property int|null $void_approved_by
 * @property string|null $void_reason
 * @property string|null $notes
 * @property-read SalesOrder|null $order
 * @property-read Collection<int, SalesInvoiceLine> $lines
 * @property-read Collection<int, Payment> $payments
 * @property-read User|null $creator
 * @property-read User|null $poster
 */
class SalesInvoice extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    public const string CHANNEL_DEPOT = 'depot';

    public const string CHANNEL_DELIVERY = 'delivery';

    public const string CHANNEL_VAN_CREDIT = 'van_credit';

    /** @var list<string> */
    public const array CHANNELS = [
        self::CHANNEL_DEPOT,
        self::CHANNEL_DELIVERY,
        self::CHANNEL_VAN_CREDIT,
    ];

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_POSTED = 'posted';

    public const string STATUS_VOID = 'void';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_POSTED,
        self::STATUS_VOID,
    ];

    protected $table = 'sales_invoices';

    protected $fillable = [
        'invoice_no',
        'branch_id',
        'order_id',
        'customer_id',
        'walk_in_name',
        'walk_in_id_number',
        'channel',
        'fs_number',
        'status',
        'goods_pre_vat',
        'vat_total',
        'goods_incl_vat',
        'deposit_total',
        'empties_credit_total',
        'net_due',
        'due_date',
        'created_by',
        'posted_by',
        'posted_at',
        'reversed_by_id',
        'reversal_of_id',
        'void_requested_by',
        'void_approved_by',
        'void_reason',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $invoice): void {
            if (! in_array($invoice->channel, self::CHANNELS, true)) {
                throw new InvalidArgumentException("Invalid sales invoice channel [{$invoice->channel}].");
            }
            if (! in_array($invoice->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid sales invoice status [{$invoice->status}].");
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
            'deposit_total' => 'decimal:2',
            'empties_credit_total' => 'decimal:2',
            'net_due' => 'decimal:2',
            'due_date' => 'immutable_date',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'order_id');
    }

    /**
     * @return HasMany<SalesInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class, 'sales_invoice_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id');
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
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function printTemplate(): string
    {
        return 'sales.invoice';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        $this->loadMissing('lines');

        return [
            'invoice_no' => $this->invoice_no,
            'fs_number' => $this->fs_number,
            'channel' => $this->channel,
            'customer_id' => $this->customer_id,
            'walk_in_name' => $this->walk_in_name,
            'walk_in_id_number' => $this->walk_in_id_number,
            'goods_pre_vat' => $this->goods_pre_vat,
            'vat_total' => $this->vat_total,
            'goods_incl_vat' => $this->goods_incl_vat,
            'deposit_total' => $this->deposit_total,
            'empties_credit_total' => $this->empties_credit_total,
            'net_due' => $this->net_due,
            'status' => $this->status,
            'lines' => $this->lines->toArray(),
        ];
    }
}
