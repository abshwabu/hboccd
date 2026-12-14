<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $business_date
 * @property string $expected_cash
 * @property string $counted_cash
 * @property string $cash_variance
 * @property string $expected_bank
 * @property string $confirmed_bank
 * @property string $bank_variance
 * @property int|null $checklist_run_id
 * @property string $status
 * @property int|null $cashier_id
 * @property int|null $supervisor_id
 * @property CarbonImmutable|null $closed_at
 * @property string|null $notes
 * @property-read User|null $cashier
 * @property-read User|null $supervisor
 */
class DayClosing extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_OPEN = 'open';

    public const string STATUS_SUBMITTED = 'submitted';

    public const string STATUS_CLOSED = 'closed';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_SUBMITTED,
        self::STATUS_CLOSED,
    ];

    protected $table = 'day_closings';

    protected $fillable = [
        'branch_id',
        'business_date',
        'expected_cash',
        'counted_cash',
        'cash_variance',
        'expected_bank',
        'confirmed_bank',
        'bank_variance',
        'checklist_run_id',
        'status',
        'cashier_id',
        'supervisor_id',
        'closed_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $closing): void {
            if (! in_array($closing->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid day closing status [{$closing->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_date' => 'immutable_date',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'cash_variance' => 'decimal:2',
            'expected_bank' => 'decimal:2',
            'confirmed_bank' => 'decimal:2',
            'bank_variance' => 'decimal:2',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
