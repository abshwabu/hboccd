<?php

namespace App\Modules\Credit\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $customer_id
 * @property int|null $invoice_id
 * @property int $requested_by
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property string $reason
 * @property CarbonImmutable $expires_at
 * @property bool $single_use
 * @property CarbonImmutable|null $consumed_at
 * @property string $status
 */
class CreditException extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_CONSUMED = 'consumed';

    public const string STATUS_REJECTED = 'rejected';

    public const string STATUS_EXPIRED = 'expired';

    protected $table = 'credit_exceptions';

    protected $attributes = [
        'single_use' => true,
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'branch_id',
        'customer_id',
        'invoice_id',
        'requested_by',
        'approved_by',
        'approved_at',
        'reason',
        'expires_at',
        'single_use',
        'consumed_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'single_use' => 'boolean',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
