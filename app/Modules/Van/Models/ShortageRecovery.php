<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property int $trip_settlement_id
 * @property int $salesman_id
 * @property string $amount
 * @property string $variance_type
 * @property string $policy
 * @property string $status
 * @property string|null $notes
 * @property-read Trip $trip
 * @property-read TripSettlement $settlement
 */
class ShortageRecovery extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_REQUESTED = 'requested';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_DEDUCTED = 'deducted';

    public const string STATUS_WAIVED = 'waived';

    protected $table = 'shortage_recoveries';

    protected $attributes = [
        'status' => self::STATUS_REQUESTED,
    ];

    protected $fillable = [
        'branch_id',
        'trip_id',
        'trip_settlement_id',
        'salesman_id',
        'amount',
        'variance_type',
        'policy',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    /**
     * @return BelongsTo<TripSettlement, $this>
     */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(TripSettlement::class, 'trip_settlement_id');
    }
}
