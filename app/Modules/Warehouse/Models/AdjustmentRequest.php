<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $request_no
 * @property int $branch_id
 * @property int|null $count_session_id
 * @property string $status
 * @property string $reason
 * @property string|null $independent_recount_ref
 * @property string|null $explanation
 * @property string|null $corrective_action
 * @property string $total_value
 * @property bool $requires_gm_approval
 * @property int $requested_by
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $gm_approved_by
 * @property CarbonImmutable|null $gm_approved_at
 * @property int|null $posted_by
 * @property CarbonImmutable|null $posted_at
 * @property string|null $rejection_reason
 * @property-read CountSession|null $countSession
 * @property-read User $requester
 * @property-read User|null $approver
 * @property-read User|null $gmApprover
 * @property-read User|null $poster
 * @property-read Collection<int, AdjustmentRequestLine> $lines
 */
class AdjustmentRequest extends Model
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_REQUESTED = 'requested';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_POSTED = 'posted';

    public const string STATUS_REJECTED = 'rejected';

    protected $table = 'adjustment_requests';

    protected $fillable = [
        'request_no',
        'branch_id',
        'count_session_id',
        'status',
        'reason',
        'independent_recount_ref',
        'explanation',
        'corrective_action',
        'total_value',
        'requires_gm_approval',
        'requested_by',
        'approved_by',
        'approved_at',
        'gm_approved_by',
        'gm_approved_at',
        'posted_by',
        'posted_at',
        'rejection_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_gm_approval' => 'boolean',
            'approved_at' => 'immutable_datetime',
            'gm_approved_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<CountSession, $this>
     */
    public function countSession(): BelongsTo
    {
        return $this->belongsTo(CountSession::class, 'count_session_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function gmApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gm_approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return HasMany<AdjustmentRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(AdjustmentRequestLine::class, 'adjustment_request_id');
    }
}
