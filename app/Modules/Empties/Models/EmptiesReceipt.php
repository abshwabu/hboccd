<?php

namespace App\Modules\Empties\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $receipt_no
 * @property int $branch_id
 * @property CarbonImmutable $received_at
 * @property string $party_type
 * @property int|null $party_id
 * @property string $reference_type
 * @property int|null $reference_id
 * @property int|null $route_id
 * @property string|null $vehicle_plate
 * @property int $clerk_id
 * @property string $status
 * @property bool $sort_completed
 * @property string $total_credit_etb
 * @property array<string, mixed>|null $balance_before
 * @property array<string, mixed>|null $balance_after
 * @property CarbonImmutable|null $posted_at
 * @property string|null $notes
 * @property-read User $clerk
 * @property-read Collection<int, EmptiesReceiptLine> $lines
 */
class EmptiesReceipt extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    public const string REF_VAN_SETTLEMENT = 'van_settlement';

    public const string REF_CUSTOMER_DEPOT = 'customer_depot';

    public const string REF_FROM_BOTTLER = 'from_bottler';

    public const string REF_TO_BOTTLER = 'to_bottler';

    /**
     * @var list<string>
     */
    public const array REFERENCE_TYPES = [
        self::REF_VAN_SETTLEMENT,
        self::REF_CUSTOMER_DEPOT,
        self::REF_FROM_BOTTLER,
        self::REF_TO_BOTTLER,
    ];

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_COUNTED = 'counted';

    public const string STATUS_POSTED = 'posted';

    protected $table = 'empties_receipts';

    protected $fillable = [
        'receipt_no',
        'branch_id',
        'received_at',
        'party_type',
        'party_id',
        'reference_type',
        'reference_id',
        'route_id',
        'vehicle_plate',
        'clerk_id',
        'status',
        'sort_completed',
        'total_credit_etb',
        'balance_before',
        'balance_after',
        'posted_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'immutable_datetime',
            'sort_completed' => 'boolean',
            'total_credit_etb' => 'decimal:2',
            'balance_before' => 'array',
            'balance_after' => 'array',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function clerk(): BelongsTo
    {
        return $this->belongsTo(User::class, 'clerk_id');
    }

    /**
     * @return HasMany<EmptiesReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(EmptiesReceiptLine::class, 'empties_receipt_id');
    }

    public function printTemplate(): string
    {
        return 'documents::prints.empties-receipt';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        $this->loadMissing(['lines', 'clerk']);

        return [
            'receipt_no' => $this->receipt_no,
            'branch_id' => $this->branch_id,
            'received_at' => $this->received_at->toIso8601String(),
            'party_type' => $this->party_type,
            'party_id' => $this->party_id,
            'reference_type' => $this->reference_type,
            'total_credit_etb' => $this->total_credit_etb,
            'balance_before' => $this->balance_before,
            'balance_after' => $this->balance_after,
            'lines' => $this->lines->toArray(),
        ];
    }
}
