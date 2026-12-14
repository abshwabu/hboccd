<?php

namespace App\Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $adjustment_request_id
 * @property int|null $product_id
 * @property int|null $returnable_item_id
 * @property int|null $batch_id
 * @property int|null $location_id
 * @property int $qty_delta_units
 * @property string $unit_cost
 * @property string $line_value
 * @property-read AdjustmentRequest $request
 */
class AdjustmentRequestLine extends Model
{
    protected $table = 'adjustment_request_lines';

    protected $fillable = [
        'adjustment_request_id',
        'product_id',
        'returnable_item_id',
        'batch_id',
        'location_id',
        'qty_delta_units',
        'unit_cost',
        'line_value',
    ];

    /**
     * @return BelongsTo<AdjustmentRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(AdjustmentRequest::class, 'adjustment_request_id');
    }
}
