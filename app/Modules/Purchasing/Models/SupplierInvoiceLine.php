<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $supplier_invoice_id
 * @property int $product_id
 * @property int $qty_cases
 * @property string|null $unit_price
 * @property string|null $service_charge_per_case
 * @property string|null $bottler_line_total
 * @property string $recomputed_line_total
 * @property string $line_total
 * @property string $line_total_difference
 * @property string $excise_amount
 * @property string $service_charge_amount
 */
class SupplierInvoiceLine extends Model
{
    protected $table = 'supplier_invoice_lines';

    protected $fillable = [
        'supplier_invoice_id',
        'product_id',
        'qty_cases',
        'unit_price',
        'service_charge_per_case',
        'bottler_line_total',
        'recomputed_line_total',
        'line_total',
        'line_total_difference',
        'excise_amount',
        'service_charge_amount',
    ];

    protected function casts(): array
    {
        return [
            'qty_cases' => 'integer',
            'unit_price' => 'decimal:4',
            'service_charge_per_case' => 'decimal:2',
            'bottler_line_total' => 'decimal:2',
            'recomputed_line_total' => 'decimal:2',
            'line_total' => 'decimal:2',
            'line_total_difference' => 'decimal:2',
            'excise_amount' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<SupplierInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id');
    }
}
