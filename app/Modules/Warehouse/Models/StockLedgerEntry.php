<?php

namespace App\Modules\Warehouse\Models;

use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Append-only stock ledger entry. UPDATE and DELETE are blocked by both Eloquent guards and DB triggers.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int $batch_id
 * @property int $location_id
 * @property string $status
 * @property int $qty_delta_units
 * @property string $document_type
 * @property int $document_id
 * @property string $document_no
 * @property int|null $user_id
 * @property CarbonInterface $posted_at
 * @property string|null $reason
 * @property int|null $reversal_of_id
 */
class StockLedgerEntry extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    protected $table = 'stock_ledger';

    protected $fillable = [
        'branch_id',
        'product_id',
        'batch_id',
        'location_id',
        'status',
        'qty_delta_units',
        'document_type',
        'document_id',
        'document_no',
        'user_id',
        'posted_at',
        'reason',
        'reversal_of_id',
    ];

    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'product_id' => 'integer',
            'batch_id' => 'integer',
            'location_id' => 'integer',
            'qty_delta_units' => 'integer',
            'document_id' => 'integer',
            'user_id' => 'integer',
            'reversal_of_id' => 'integer',
            'posted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $entry): void {
            if (! in_array($entry->status, StockStatus::ALL, true)) {
                throw new InvalidArgumentException("Invalid stock status [{$entry->status}].");
            }

            if ($entry->qty_delta_units === 0) {
                throw new InvalidArgumentException('Stock ledger qty_delta_units cannot be zero.');
            }
        });

        static::updating(static function (): never {
            throw new ImmutableDocumentException('stock_ledger is append-only; entries cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new ImmutableDocumentException('stock_ledger is append-only; entries cannot be deleted.');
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

    /**
     * @return BelongsTo<self, $this>
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }
}
