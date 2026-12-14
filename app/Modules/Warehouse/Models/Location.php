<?php

namespace App\Modules\Warehouse\Models;

use App\Support\Concerns\Archivable;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $zone_id
 * @property string $code
 * @property string|null $aisle
 * @property string|null $rack
 * @property string|null $level
 * @property int $capacity_units
 * @property int|null $max_stack_height
 * @property int $pick_priority
 * @property string $status
 * @property array<string, mixed>|null $shareable_rule
 * @property-read Zone $zone
 */
class Location extends Model
{
    use Archivable;
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_INACTIVE = 'inactive';

    public const string STATUS_BLOCKED = 'blocked';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_INACTIVE,
        self::STATUS_BLOCKED,
    ];

    protected $table = 'locations';

    protected $attributes = [
        'capacity_units' => 0,
        'pick_priority' => 100,
        'status' => self::STATUS_ACTIVE,
    ];

    protected $fillable = [
        'branch_id',
        'zone_id',
        'code',
        'aisle',
        'rack',
        'level',
        'capacity_units',
        'max_stack_height',
        'pick_priority',
        'status',
        'shareable_rule',
    ];

    protected function casts(): array
    {
        return [
            'capacity_units' => 'integer',
            'max_stack_height' => 'integer',
            'pick_priority' => 'integer',
            'shareable_rule' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $location): void {
            if (! in_array($location->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid location status [{$location->status}].");
            }
        });
    }

    /**
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function allowsMixedSkus(): bool
    {
        return (bool) ($this->shareable_rule['allow_mixed_skus'] ?? false);
    }

    public function allowsMixedBatches(): bool
    {
        return (bool) ($this->shareable_rule['allow_mixed_batches'] ?? false);
    }
}
