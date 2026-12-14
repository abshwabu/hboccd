<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $po_no
 * @property int $supplier_id
 * @property int|null $plant_id
 * @property string $status
 * @property CarbonImmutable|null $expected_date
 * @property string|null $bottler_order_ref
 * @property int|null $prepared_by
 * @property int|null $checked_by
 * @property CarbonInterface|null $checked_at
 * @property int|null $approved_by
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $confirmed_at
 * @property string|null $notes
 * @property-read Collection<int, PurchaseOrderLine> $lines
 */
class PurchaseOrder extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_CHECKED = 'checked';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_SENT = 'sent';

    public const string STATUS_CONFIRMED = 'confirmed';

    public const string STATUS_PARTIALLY_RECEIVED = 'partially_received';

    public const string STATUS_RECEIVED = 'received';

    public const string STATUS_CLOSED = 'closed';

    public const string STATUS_CANCELLED = 'cancelled';

    protected $table = 'purchase_orders';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'branch_id',
        'po_no',
        'supplier_id',
        'plant_id',
        'status',
        'expected_date',
        'bottler_order_ref',
        'prepared_by',
        'checked_by',
        'checked_at',
        'approved_by',
        'approved_at',
        'sent_at',
        'confirmed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expected_date' => 'immutable_date',
            'checked_at' => 'datetime',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }
}
