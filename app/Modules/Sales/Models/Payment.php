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
 * @property int $branch_id
 * @property string $payment_no
 * @property int|null $invoice_id
 * @property int|null $customer_id
 * @property string $method
 * @property int|null $bank_account_id
 * @property string|null $transaction_ref
 * @property string|null $receipt_photo
 * @property string $amount
 * @property string $status
 * @property int|null $received_by
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
 * @property string|null $notes
 * @property-read SalesInvoice|null $invoice
 * @property-read Collection<int, PaymentAllocation> $allocations
 * @property-read User|null $receiver
 * @property-read User|null $confirmer
 */
class Payment extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string METHOD_CASH = 'cash';

    public const string METHOD_BANK = 'bank';

    public const string METHOD_CHEQUE = 'cheque';

    public const string METHOD_PREPAID = 'prepaid';

    public const string METHOD_CREDIT = 'credit';

    /**
     * Allowed payment methods — strictly NO mobile money.
     *
     * @var list<string>
     */
    public const array METHODS = [
        self::METHOD_CASH,
        self::METHOD_BANK,
        self::METHOD_CHEQUE,
        self::METHOD_PREPAID,
        self::METHOD_CREDIT,
    ];

    public const string STATUS_UNCONFIRMED = 'unconfirmed';

    public const string STATUS_CONFIRMED = 'confirmed';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_UNCONFIRMED,
        self::STATUS_CONFIRMED,
    ];

    protected $table = 'payments';

    protected $fillable = [
        'branch_id',
        'payment_no',
        'invoice_id',
        'customer_id',
        'method',
        'bank_account_id',
        'transaction_ref',
        'receipt_photo',
        'amount',
        'status',
        'received_by',
        'confirmed_by',
        'confirmed_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $payment): void {
            if (! in_array($payment->method, self::METHODS, true)) {
                throw new InvalidArgumentException("Invalid payment method [{$payment->method}]. Mobile money is not accepted.");
            }
            if (! in_array($payment->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid payment status [{$payment->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }

    /**
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
