<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $approvable_type
 * @property int $approvable_id
 * @property int|null $approval_rule_id
 * @property string $value
 * @property string $status
 * @property int $requested_by
 * @property CarbonImmutable|null $completed_at
 * @property-read Collection<int, ApprovalStep> $steps
 */
class ApprovalRequest extends Model
{
    use BelongsToBranch;

    protected $table = 'approval_requests';

    protected $fillable = [
        'branch_id',
        'approvable_type',
        'approvable_id',
        'approval_rule_id',
        'value',
        'status',
        'requested_by',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'approvable_id' => 'integer',
            'approval_rule_id' => 'integer',
            'value' => 'string',
            'requested_by' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<ApprovalRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(ApprovalRule::class, 'approval_rule_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasMany<ApprovalStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalStep::class, 'request_id')->orderBy('sequence');
    }

    public function currentPendingStep(): ?ApprovalStep
    {
        /** @var ApprovalStep|null $step */
        $step = $this->steps()->where('status', 'pending')->orderBy('sequence')->first();

        return $step;
    }
}
