<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audited record of a supervisor-approved FEFO override (counted for the FEFO compliance KPI).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int $released_batch_id
 * @property int $older_batch_id
 * @property int $qty_units
 * @property int $supervisor_id
 * @property string $reason
 * @property string|null $document_type
 * @property int|null $document_id
 * @property CarbonInterface $overridden_at
 */
class FefoOverride extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'fefo_overrides';

    protected $fillable = [
        'branch_id',
        'product_id',
        'released_batch_id',
        'older_batch_id',
        'qty_units',
        'supervisor_id',
        'reason',
        'document_type',
        'document_id',
        'overridden_at',
    ];

    protected function casts(): array
    {
        return [
            'qty_units' => 'integer',
            'overridden_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function releasedBatch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'released_batch_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function olderBatch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'older_batch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
