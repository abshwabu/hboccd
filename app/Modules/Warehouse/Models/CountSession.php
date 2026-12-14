<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $count_no
 * @property string $type
 * @property CarbonImmutable $planned_date
 * @property int|null $zone_id
 * @property int|null $witness_user_id
 * @property string $status
 * @property int|null $created_by
 * @property string|null $notes
 * @property-read Zone|null $zone
 * @property-read User|null $witness
 * @property-read User|null $creator
 * @property-read Collection<int, CountLine> $lines
 */
class CountSession extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_SPOT = 'spot';

    public const string TYPE_WEEKLY_SECTION = 'weekly_section';

    public const string TYPE_MONTHLY_FULL = 'monthly_full';

    public const string TYPE_CYCLE = 'cycle';

    public const string TYPE_SURPRISE = 'surprise';

    /**
     * @var list<string>
     */
    public const array TYPES = [
        self::TYPE_SPOT,
        self::TYPE_WEEKLY_SECTION,
        self::TYPE_MONTHLY_FULL,
        self::TYPE_CYCLE,
        self::TYPE_SURPRISE,
    ];

    public const string STATUS_PLANNED = 'planned';

    public const string STATUS_COUNTING = 'counting';

    public const string STATUS_SYSTEM_ENTERED = 'system_entered';

    public const string STATUS_REVIEWING = 'reviewing';

    public const string STATUS_CLOSED = 'closed';

    protected $table = 'count_sessions';

    protected $fillable = [
        'branch_id',
        'count_no',
        'type',
        'planned_date',
        'zone_id',
        'witness_user_id',
        'status',
        'created_by',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_date' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'zone_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function witness(): BelongsTo
    {
        return $this->belongsTo(User::class, 'witness_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<CountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(CountLine::class, 'session_id');
    }
}
