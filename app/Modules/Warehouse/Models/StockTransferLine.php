<?php

namespace App\Modules\Warehouse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $stock_transfer_id
 * @property int $product_id
 * @property int $batch_id
 * @property int $qty_units
 * @property list<int>|null $dispatch_ledger_ids
 * @property list<int>|null $receive_ledger_ids
 */
class StockTransferLine extends Model
{
    protected $table = 'stock_transfer_lines';

    protected $fillable = [
        'stock_transfer_id',
        'product_id',
        'batch_id',
        'qty_units',
        'dispatch_ledger_ids',
        'receive_ledger_ids',
    ];

    protected function casts(): array
    {
        return [
            'qty_units' => 'integer',
            'dispatch_ledger_ids' => 'array',
            'receive_ledger_ids' => 'array',
        ];
    }

    /**
     * @return BelongsTo<StockTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
