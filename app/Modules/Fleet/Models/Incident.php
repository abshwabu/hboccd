<?php

namespace App\Modules\Fleet\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $vehicle_id
 * @property int|null $trip_id
 * @property int|null $trip_incident_id
 * @property string $type
 * @property CarbonImmutable $occurred_at
 * @property string $location
 * @property string $description
 * @property string|null $police_report_ref
 * @property string|null $insurance_claim_ref
 * @property string $insurance_claim_status
 * @property string $estimated_loss
 * @property list<string>|null $photos
 * @property int|null $supervisor_id
 */
class Incident extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_ACCIDENT = 'accident';

    public const string TYPE_THEFT = 'theft';

    public const string TYPE_BREAKDOWN = 'breakdown';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_ACCIDENT,
        self::TYPE_THEFT,
        self::TYPE_BREAKDOWN,
    ];

    protected $table = 'incidents';

    protected $attributes = [
        'insurance_claim_status' => 'none',
        'estimated_loss' => '0.00',
    ];

    protected $fillable = [
        'branch_id',
        'vehicle_id',
        'trip_id',
        'trip_incident_id',
        'type',
        'occurred_at',
        'location',
        'description',
        'police_report_ref',
        'insurance_claim_ref',
        'insurance_claim_status',
        'estimated_loss',
        'photos',
        'supervisor_id',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'estimated_loss' => 'decimal:2',
            'photos' => 'array',
        ];
    }
}
