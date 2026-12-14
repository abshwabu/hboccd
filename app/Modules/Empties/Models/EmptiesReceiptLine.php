<?php

namespace App\Modules\Empties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $empties_receipt_id
 * @property int|null $returnable_item_id
 * @property int|null $empty_case_product_id
 * @property int $qty_counted_at_source
 * @property int|null $qty_recounted_at_warehouse
 * @property int $count_difference
 * @property int $qty_good
 * @property int $qty_damaged
 * @property int $qty_foreign
 * @property int $qty_broken
 * @property string $deposit_per_unit
 * @property string $line_value
 * @property string|null $notes
 * @property-read EmptiesReceipt $receipt
 */
class EmptiesReceiptLine extends Model
{
    protected $table = 'empties_receipt_lines';

    protected $fillable = [
        'empties_receipt_id',
        'returnable_item_id',
        'empty_case_product_id',
        'qty_counted_at_source',
        'qty_recounted_at_warehouse',
        'count_difference',
        'qty_good',
        'qty_damaged',
        'qty_foreign',
        'qty_broken',
        'deposit_per_unit',
        'line_value',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deposit_per_unit' => 'decimal:2',
            'line_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<EmptiesReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(EmptiesReceipt::class, 'empties_receipt_id');
    }
}
