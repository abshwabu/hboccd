<?php

namespace App\Modules\Parties\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $customer_id
 * @property string $credit_limit
 * @property int $terms_days
 * @property int|null $price_tier_id
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property string $status
 * @property int $proposed_by
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property string|null $reason
 * @property-read Customer $customer
 */
class CustomerTermChange extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_REJECTED = 'rejected';

    protected $table = 'customer_term_changes';

    protected $fillable = [
        'branch_id',
        'customer_id',
        'credit_limit',
        'terms_days',
        'price_tier_id',
        'effective_from',
        'effective_to',
        'status',
        'proposed_by',
        'approved_by',
        'approved_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'terms_days' => 'integer',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }
}
