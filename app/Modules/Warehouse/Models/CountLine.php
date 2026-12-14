<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $session_id
 * @property int|null $product_id
 * @property int|null $returnable_item_id
 * @property int|null $batch_id
 * @property int|null $location_id
 * @property int|null $count1_cases
 * @property int|null $count1_loose
 * @property int|null $recount_cases
 * @property int|null $recount_loose
 * @property int|null $counter_id
 * @property int|null $recounter_id
 * @property int|null $system_units
 * @property int|null $variance_units
 * @property string|null $reason_code
 * @property string|null $notes
 * @property string|null $client_uuid
 * @property-read CountSession $session
 * @property-read Batch|null $batch
 * @property-read Location|null $location
 * @property-read User|null $counter
 * @property-read User|null $recounter
 */
class CountLine extends Model
{
    /**
     * Canonical count variance reason codes A–G.
     *
     * @var list<string>
     */
    public const array REASON_CODES = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];

    protected $table = 'count_lines';

    protected $fillable = [
        'session_id',
        'product_id',
        'returnable_item_id',
        'batch_id',
        'location_id',
        'count1_cases',
        'count1_loose',
        'recount_cases',
        'recount_loose',
        'counter_id',
        'recounter_id',
        'system_units',
        'variance_units',
        'reason_code',
        'notes',
        'client_uuid',
    ];

    /**
     * @return BelongsTo<CountSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CountSession::class, 'session_id');
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recounter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recounter_id');
    }
}
