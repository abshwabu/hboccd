<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $source_type
 * @property int $source_id
 * @property CarbonImmutable $due_at
 * @property int|null $owner_id
 * @property string $status
 * @property string|null $findings
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $last_reminded_at
 * @property-read User|null $owner
 */
class Investigation extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_OPEN = 'open';

    public const string STATUS_IN_PROGRESS = 'in_progress';

    public const string STATUS_RESOLVED = 'resolved';

    public const string STATUS_ESCALATED = 'escalated';

    protected $table = 'investigations';

    protected $fillable = [
        'branch_id',
        'source_type',
        'source_id',
        'due_at',
        'owner_id',
        'status',
        'findings',
        'resolved_at',
        'last_reminded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'last_reminded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
