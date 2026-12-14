<?php

namespace App\Modules\Purchasing\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $claim_no
 * @property int $supplier_id
 * @property int|null $po_id
 * @property int|null $supplier_invoice_id
 * @property int|null $grn_id
 * @property int|null $product_id
 * @property int $qty_cases
 * @property string $claim_type
 * @property list<string>|null $batch_codes
 * @property string $amount
 * @property CarbonImmutable|null $delivery_date
 * @property CarbonImmutable $deadline
 * @property string $status
 * @property int|null $created_by
 * @property string|null $notes
 */
class Claim extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_SHORTAGE = 'shortage';

    public const string TYPE_DAMAGE = 'damage';

    public const string TYPE_QUALITY = 'quality';

    public const string TYPE_EXPIRY = 'expiry';

    public const string STATUS_OPEN = 'open';

    public const string STATUS_SUBMITTED = 'submitted';

    public const string STATUS_ACCEPTED = 'accepted';

    public const string STATUS_REJECTED = 'rejected';

    public const string STATUS_CREDITED = 'credited';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_SHORTAGE,
        self::TYPE_DAMAGE,
        self::TYPE_QUALITY,
        self::TYPE_EXPIRY,
    ];

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_SUBMITTED,
        self::STATUS_ACCEPTED,
        self::STATUS_REJECTED,
        self::STATUS_CREDITED,
    ];

    protected $table = 'claims';

    protected $attributes = [
        'status' => self::STATUS_OPEN,
        'amount' => '0.00',
        'qty_cases' => 0,
    ];

    protected $fillable = [
        'branch_id',
        'claim_no',
        'supplier_id',
        'po_id',
        'supplier_invoice_id',
        'grn_id',
        'product_id',
        'qty_cases',
        'claim_type',
        'batch_codes',
        'amount',
        'delivery_date',
        'deadline',
        'status',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_cases' => 'integer',
            'batch_codes' => 'array',
            'amount' => 'decimal:2',
            'delivery_date' => 'immutable_date',
            'deadline' => 'immutable_date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $claim): void {
            if (! in_array($claim->claim_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid claim type [{$claim->claim_type}].");
            }
            if (! in_array($claim->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid claim status [{$claim->status}].");
            }
        });
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class, 'claim_id');
    }
}
