<?php

namespace App\Modules\Warehouse\Models;

use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Derived stock balance per (branch, product, batch, location, status).
 * Always mutated inside a transaction alongside an append-only `stock_ledger` entry.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int $batch_id
 * @property int $location_id
 * @property string $status
 * @property int $quantity_units
 */
class StockBalance extends Model
{
    use BelongsToBranch;

    protected $table = 'stock_balances';

    protected $fillable = [
        'branch_id',
        'product_id',
        'batch_id',
        'location_id',
        'status',
        'quantity_units',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'product_id' => 'integer',
            'batch_id' => 'integer',
            'location_id' => 'integer',
            'quantity_units' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $balance): void {
            if (! in_array($balance->status, StockStatus::ALL, true)) {
                throw new InvalidArgumentException("Invalid stock status [{$balance->status}].");
            }
        });
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
