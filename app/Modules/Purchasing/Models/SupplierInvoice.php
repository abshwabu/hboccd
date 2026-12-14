<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $invoice_no
 * @property int $supplier_id
 * @property int|null $po_id
 * @property CarbonImmutable $invoice_date
 * @property string $supplier_invoice_no
 * @property string|null $delivery_note_no
 * @property string|null $load_number
 * @property string|null $withholding_invoice_no
 * @property string $payment_method
 * @property array<string, mixed>|null $bank_refs
 * @property string $status
 * @property string $total_a
 * @property string $total_b
 * @property string $total_c
 * @property string $total_d
 * @property string $total_e
 * @property string $total_f
 * @property string $total_g
 * @property string $total_h
 * @property string $total_i
 * @property array<string, string>|null $bottler_totals
 * @property array<string, string>|null $computed_differences
 * @property string $max_difference_amount
 * @property bool $requires_difference_ack
 * @property int|null $difference_acknowledged_by
 * @property CarbonInterface|null $difference_acknowledged_at
 * @property string|null $difference_ack_reason
 * @property int|null $registered_by
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property string|null $notes
 * @property-read Collection<int, SupplierInvoiceLine> $lines
 */
class SupplierInvoice extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_REGISTERED = 'registered';

    public const string STATUS_MATCHED = 'matched';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_PAID = 'paid';

    protected $table = 'supplier_invoices';

    protected $attributes = [
        'payment_method' => 'bank',
        'status' => self::STATUS_REGISTERED,
        'total_a' => '0.00',
        'total_b' => '0.00',
        'total_c' => '0.00',
        'total_d' => '0.00',
        'total_e' => '0.00',
        'total_f' => '0.00',
        'total_g' => '0.00',
        'total_h' => '0.00',
        'total_i' => '0.00',
        'max_difference_amount' => '0.00',
        'requires_difference_ack' => false,
    ];

    protected $fillable = [
        'branch_id',
        'invoice_no',
        'supplier_id',
        'po_id',
        'invoice_date',
        'supplier_invoice_no',
        'delivery_note_no',
        'load_number',
        'withholding_invoice_no',
        'payment_method',
        'bank_refs',
        'status',
        'total_a',
        'total_b',
        'total_c',
        'total_d',
        'total_e',
        'total_f',
        'total_g',
        'total_h',
        'total_i',
        'bottler_totals',
        'computed_differences',
        'max_difference_amount',
        'requires_difference_ack',
        'difference_acknowledged_by',
        'difference_acknowledged_at',
        'difference_ack_reason',
        'registered_by',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'immutable_date',
            'bank_refs' => 'array',
            'bottler_totals' => 'array',
            'computed_differences' => 'array',
            'total_a' => 'decimal:2',
            'total_b' => 'decimal:2',
            'total_c' => 'decimal:2',
            'total_d' => 'decimal:2',
            'total_e' => 'decimal:2',
            'total_f' => 'decimal:2',
            'total_g' => 'decimal:2',
            'total_h' => 'decimal:2',
            'total_i' => 'decimal:2',
            'max_difference_amount' => 'decimal:2',
            'requires_difference_ack' => 'boolean',
            'difference_acknowledged_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<SupplierInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierInvoiceLine::class);
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'difference_acknowledged_by');
    }

    public function hasUnacknowledgedDifference(): bool
    {
        return $this->requires_difference_ack && $this->difference_acknowledged_at === null;
    }
}
