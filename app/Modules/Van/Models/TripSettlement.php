<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $settlement_no
 * @property int $branch_id
 * @property int $trip_id
 * @property array<string, mixed> $expected_values_snapshot
 * @property string $counted_cash
 * @property string $counted_bank
 * @property string $collections_of_old_debts
 * @property array<string, mixed>|null $variances
 * @property string $status
 * @property array<string, mixed>|null $signoffs
 * @property int|null $posted_by
 * @property CarbonImmutable|null $posted_at
 * @property int|null $reversed_by_id
 * @property int|null $reversal_of_id
 * @property string|null $notes
 * @property-read Trip $trip
 */
class TripSettlement extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_POSTED = 'posted';

    public const string STATUS_SIGNED = 'signed';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_POSTED,
        self::STATUS_SIGNED,
    ];

    protected $table = 'trip_settlements';

    protected $fillable = [
        'settlement_no',
        'branch_id',
        'trip_id',
        'expected_values_snapshot',
        'counted_cash',
        'counted_bank',
        'collections_of_old_debts',
        'variances',
        'status',
        'signoffs',
        'posted_by',
        'posted_at',
        'reversed_by_id',
        'reversal_of_id',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $settlement): void {
            if (! in_array($settlement->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid trip settlement status [{$settlement->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_values_snapshot' => 'array',
            'counted_cash' => 'decimal:2',
            'counted_bank' => 'decimal:2',
            'collections_of_old_debts' => 'decimal:2',
            'variances' => 'array',
            'signoffs' => 'array',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    public function printTemplate(): string
    {
        return 'van.trip-settlement';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        return [
            'settlement_no' => $this->settlement_no,
            'trip_id' => $this->trip_id,
            'expected_values_snapshot' => $this->expected_values_snapshot,
            'counted_cash' => $this->counted_cash,
            'counted_bank' => $this->counted_bank,
            'variances' => $this->variances ?? [],
            'status' => $this->status,
            'signoffs' => $this->signoffs ?? [],
            'posted_at' => $this->posted_at?->toIso8601String(),
        ];
    }
}
