<?php

namespace App\Modules\Sales\Models;

use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $payment_id
 * @property int $invoice_id
 * @property string $amount
 * @property CarbonImmutable $allocated_at
 * @property-read Payment $payment
 * @property-read SalesInvoice $invoice
 */
class PaymentAllocation extends Model
{
    use BelongsToBranch;

    protected $table = 'payment_allocations';

    protected $fillable = [
        'branch_id',
        'payment_id',
        'invoice_id',
        'amount',
        'allocated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'allocated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    /**
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'invoice_id');
    }
}
