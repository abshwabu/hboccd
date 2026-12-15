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
 * @property string $category
 * @property string $amount
 * @property string|null $receipt_photo
 * @property bool $within_cap
 * @property int|null $approved_by
 * @property string|null $notes
 * @property-read Trip $trip
 */
class TripExpense extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'trip_expenses';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'category',
        'amount',
        'receipt_photo',
        'within_cap',
        'approved_by',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'within_cap' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }
}
