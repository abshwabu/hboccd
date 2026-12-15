<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property string $type
 * @property string|null $police_report_ref
 * @property array<string, mixed>|null $supervisor_count
 * @property string $insurance_claim_status
 * @property string|null $description
 * @property int|null $reported_by
 * @property-read Trip $trip
 */
class TripIncident extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_BREAKDOWN = 'breakdown';

    public const string TYPE_ACCIDENT = 'accident';

    public const string TYPE_THEFT = 'theft';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_BREAKDOWN,
        self::TYPE_ACCIDENT,
        self::TYPE_THEFT,
    ];

    public const string CLAIM_NONE = 'none';

    public const string CLAIM_FILED = 'filed';

    public const string CLAIM_UNDER_REVIEW = 'under_review';

    public const string CLAIM_SETTLED = 'settled';

    public const string CLAIM_REJECTED = 'rejected';

    /** @var list<string> */
    public const array CLAIM_STATUSES = [
        self::CLAIM_NONE,
        self::CLAIM_FILED,
        self::CLAIM_UNDER_REVIEW,
        self::CLAIM_SETTLED,
        self::CLAIM_REJECTED,
    ];

    protected $table = 'trip_incidents';

    protected $fillable = [
        'branch_id',
        'trip_id',
        'type',
        'police_report_ref',
        'supervisor_count',
        'insurance_claim_status',
        'description',
        'reported_by',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $incident): void {
            if (! in_array($incident->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid trip incident type [{$incident->type}].");
            }
            if (! in_array($incident->insurance_claim_status, self::CLAIM_STATUSES, true)) {
                throw new InvalidArgumentException("Invalid insurance_claim_status [{$incident->insurance_claim_status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'supervisor_count' => 'array',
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
