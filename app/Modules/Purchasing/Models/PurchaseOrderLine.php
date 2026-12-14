<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $product_id
 * @property int $qty_cases
 * @property int|null $confirmed_cases
 * @property int $received_cases
 * @property string|null $unit_price
 * @property string|null $service_charge_per_case
 * @property string $line_total
 * @property string|null $price_override_reason
 * @property int|null $price_overridden_by
 * @property string|null $notes
 * @property string|null $remarks
 */
class PurchaseOrderLine extends Model
{
    protected $table = 'purchase_order_lines';

    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'qty_cases',
        'confirmed_cases',
        'received_cases',
        'unit_price',
        'service_charge_per_case',
        'line_total',
        'price_override_reason',
        'price_overridden_by',
        'notes',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'qty_cases' => 'integer',
            'confirmed_cases' => 'integer',
            'received_cases' => 'integer',
            'unit_price' => 'decimal:4',
            'service_charge_per_case' => 'decimal:2',
            'line_total' => 'decimal:2',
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
