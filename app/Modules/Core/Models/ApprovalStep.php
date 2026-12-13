<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $request_id
 * @property int $sequence
 * @property string $role_key
 * @property string $status
 * @property int|null $acted_by
 * @property CarbonImmutable|null $acted_at
 * @property string|null $comment
 * @property-read ApprovalRequest $request
 */
class ApprovalStep extends Model
{
    protected $table = 'approval_steps';

    protected $fillable = [
        'request_id',
        'sequence',
        'role_key',
        'status',
        'acted_by',
        'acted_at',
        'comment',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_id' => 'integer',
            'sequence' => 'integer',
            'acted_by' => 'integer',
            'acted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'request_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
