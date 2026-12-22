<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $payment_no
 * @property int $supplier_id
 * @property int $supplier_invoice_id
 * @property string $method
 * @property int|null $bank_account_id
 * @property string|null $transaction_ref
 * @property string|null $receipt_photo
 * @property string $amount_paid
 * @property string $withholding_amount
 * @property string $status
 * @property int $created_by
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $paid_at
 * @property string|null $notes
 * @property-read SupplierInvoice $invoice
 */
class SupplierPayment extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string METHOD_CASH = 'cash';

    public const string METHOD_BANK = 'bank';

    public const string METHOD_CHEQUE = 'cheque';

    public const string STATUS_CREATED = 'created';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_PAID = 'paid';

    /** @var list<string> */
    public const array METHODS = [
        self::METHOD_CASH,
        self::METHOD_BANK,
        self::METHOD_CHEQUE,
    ];

    protected $table = 'supplier_payments';

    protected $attributes = [
        'status' => self::STATUS_CREATED,
        'withholding_amount' => '0.00',
    ];

    protected $fillable = [
        'branch_id',
        'payment_no',
        'supplier_id',
        'supplier_invoice_id',
        'method',
        'bank_account_id',
        'transaction_ref',
        'receipt_photo',
        'amount_paid',
        'withholding_amount',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_paid' => 'decimal:2',
            'withholding_amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $payment): void {
            if (! in_array($payment->method, self::METHODS, true)) {
                throw new InvalidArgumentException("Invalid supplier payment method [{$payment->method}]. Mobile money is not allowed.");
            }
        });
    }

    /**
     * @return BelongsTo<SupplierInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id');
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
