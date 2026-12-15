<?php

namespace App\Modules\Credit\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $return_no
 * @property int $branch_id
 * @property int $customer_id
 * @property int $invoice_id
 * @property CarbonImmutable $reported_at
 * @property string $reason
 * @property list<string> $evidence_attachments
 * @property list<array{product_id: int, batch_id: int, qty_units: int, line_credit_etb: string}> $lines
 * @property string $credit_amount
 * @property string $status
 * @property int $created_by
 * @property int|null $supervisor_id
 * @property CarbonImmutable|null $approved_at
 * @property list<int>|null $quarantine_case_ids
 * @property string|null $decision
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $credit_note_no
 * @property CarbonImmutable|null $credited_at
 * @property string|null $credit_target
 * @property string|null $notes
 */
class CustomerReturn extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string REASON_DELIVERY_ERROR = 'delivery_error';

    public const string REASON_TRANSIT_DAMAGE = 'transit_damage';

    public const string REASON_QUALITY_DEFECT = 'quality_defect';

    /** @var list<string> */
    public const array REASONS = [
        self::REASON_DELIVERY_ERROR,
        self::REASON_TRANSIT_DAMAGE,
        self::REASON_QUALITY_DEFECT,
    ];

    public const string STATUS_REQUESTED = 'requested';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_RECEIVED = 'received';

    public const string STATUS_DECIDED = 'decided';

    public const string STATUS_CREDITED = 'credited';

    public const string STATUS_REJECTED = 'rejected';

    protected $table = 'customer_returns';

    protected $attributes = [
        'status' => self::STATUS_REQUESTED,
        'credit_amount' => '0.00',
    ];

    protected $fillable = [
        'return_no',
        'branch_id',
        'customer_id',
        'invoice_id',
        'reported_at',
        'reason',
        'evidence_attachments',
        'lines',
        'credit_amount',
        'status',
        'created_by',
        'supervisor_id',
        'approved_at',
        'quarantine_case_ids',
        'decision',
        'decided_by',
        'decided_at',
        'credit_note_no',
        'credited_at',
        'credit_target',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'reported_at' => 'immutable_datetime',
            'evidence_attachments' => 'array',
            'lines' => 'array',
            'credit_amount' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
            'quarantine_case_ids' => 'array',
            'decided_at' => 'immutable_datetime',
            'credited_at' => 'immutable_datetime',
        ];
    }
}
