<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $log_date
 * @property int|null $supervisor_id
 * @property CarbonImmutable|null $signed_at
 * @property string|null $notes
 * @property-read User|null $supervisor
 */
class HousekeepingLog extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TEMPLATE_CODE = 'daily_housekeeping';

    protected $table = 'housekeeping_logs';

    protected $fillable = [
        'branch_id',
        'log_date',
        'supervisor_id',
        'signed_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'log_date' => 'immutable_date',
            'signed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
