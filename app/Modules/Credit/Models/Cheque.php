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
 * @property int|null $payment_id
 * @property string $cheque_no
 * @property string $bank
 * @property string $amount
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable $due_date
 * @property string $status
 * @property CarbonImmutable|null $deposited_at
 * @property CarbonImmutable|null $cleared_at
 * @property CarbonImmutable|null $bounced_at
 * @property string|null $bounce_reason
 * @property int $recorded_by
 */
class Cheque extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_RECEIVED = 'received';

    public const string STATUS_DEPOSITED = 'deposited';

    public const string STATUS_CLEARED = 'cleared';

    public const string STATUS_BOUNCED = 'bounced';

    protected $table = 'cheques';

    protected $attributes = [
        'status' => self::STATUS_RECEIVED,
    ];

    protected $fillable = [
        'branch_id',
        'customer_id',
        'payment_id',
        'cheque_no',
        'bank',
        'amount',
        'received_at',
        'due_date',
        'status',
        'deposited_at',
        'cleared_at',
        'bounced_at',
        'bounce_reason',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_at' => 'immutable_datetime',
            'due_date' => 'immutable_date',
            'deposited_at' => 'immutable_datetime',
            'cleared_at' => 'immutable_datetime',
            'bounced_at' => 'immutable_datetime',
        ];
    }
}
