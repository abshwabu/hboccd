<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property int $bank_account_id
 * @property string $transaction_ref
 * @property string $amount
 * @property CarbonImmutable $deposited_at
 * @property int $recorded_by
 * @property string|null $notes
 * @property-read Trip $trip
 */
class TripBankDeposit extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'trip_bank_deposits';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'bank_account_id',
        'transaction_ref',
        'amount',
        'deposited_at',
        'recorded_by',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'deposited_at' => 'immutable_datetime',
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
