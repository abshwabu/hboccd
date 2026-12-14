<?php

namespace App\Modules\Purchasing\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $supplier_id
 * @property int|null $claim_id
 * @property string $credit_note_no
 * @property CarbonImmutable $credit_date
 * @property string $amount
 * @property int|null $applied_to_invoice_id
 * @property int|null $recorded_by
 * @property string|null $notes
 */
class CreditNote extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'credit_notes';

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'claim_id',
        'credit_note_no',
        'credit_date',
        'amount',
        'applied_to_invoice_id',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'credit_date' => 'immutable_date',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class, 'claim_id');
    }

    /**
     * @return BelongsTo<SupplierInvoice, $this>
     */
    public function appliedInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'applied_to_invoice_id');
    }
}
