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
 * @property string $case_no
 * @property int $branch_id
 * @property string $source
 * @property int $product_id
 * @property int $batch_id
 * @property int $qty_units
 * @property int $location_id
 * @property string $status
 * @property string|null $decision
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property int|null $claim_id
 * @property int|null $destruction_certificate_id
 * @property string|null $notes
 * @property-read Batch $batch
 * @property-read Location $location
 * @property-read User|null $decidedBy
 * @property-read DestructionCertificate|null $destructionCertificate
 */
class QuarantineCase extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string SOURCE_GRN = 'grn';

    public const string SOURCE_CUSTOMER_RETURN = 'customer_return';

    public const string SOURCE_COUNT = 'count';

    public const string SOURCE_VAN = 'van';

    public const string SOURCE_OTHER = 'other';

    public const string STATUS_OPEN = 'open';

    public const string STATUS_DECIDED = 'decided';

    public const string STATUS_CLOSED = 'closed';

    public const string DECISION_RESTOCK = 'restock';

    public const string DECISION_CLAIM = 'claim';

    public const string DECISION_DESTROY = 'destroy';

    protected $table = 'quarantine_cases';

    protected $fillable = [
        'case_no',
        'branch_id',
        'source',
        'product_id',
        'batch_id',
        'qty_units',
        'location_id',
        'status',
        'decision',
        'decided_by',
        'decided_at',
        'claim_id',
        'destruction_certificate_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return BelongsTo<DestructionCertificate, $this>
     */
    public function destructionCertificate(): BelongsTo
    {
        return $this->belongsTo(DestructionCertificate::class, 'destruction_certificate_id');
    }
}
