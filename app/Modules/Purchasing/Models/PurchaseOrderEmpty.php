<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Empties to be returned to the bottler with a Purchase Order.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int|null $empty_case_product_id
 * @property int|null $returnable_item_id
 * @property int $qty
 * @property string|null $remarks
 */
class PurchaseOrderEmpty extends Model
{
    protected $table = 'purchase_order_empties';

    protected $fillable = [
        'purchase_order_id',
        'empty_case_product_id',
        'returnable_item_id',
        'qty',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
