<?php

namespace App\Modules\Receiving\Models;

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
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $grn_no
 * @property int|null $po_id
 * @property int $gate_log_id
 * @property int|null $supplier_id
 * @property CarbonImmutable $received_at
 * @property string $status
 * @property int $storekeeper_id
 * @property int|null $supervisor_id
 * @property bool $is_unordered
 * @property int|null $deviation_id
 * @property bool $requires_supervisor_signoff
 * @property list<array{type: string, product_id: int|null, qty: int}>|null $empties_received
 * @property list<array{type: string, product_id: int|null, qty: int}>|null $empties_returned
 * @property array<string, mixed>|null $empties_balance
 * @property CarbonImmutable|null $counted_at
 * @property CarbonImmutable|null $compared_at
 * @property CarbonImmutable|null $signed_at
 * @property CarbonImmutable|null $posted_at
 * @property string|null $client_uuid
 * @property string|null $notes
 * @property-read GateLog $gateLog
 * @property-read User $storekeeper
 * @property-read User|null $supervisor
 * @property-read Collection<int, GoodsReceiptLine> $lines
 */
class GoodsReceipt extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_COUNTED = 'counted';

    public const string STATUS_COMPARED = 'compared';

    public const string STATUS_SIGNED = 'signed';

    public const string STATUS_POSTED = 'posted';

    protected $table = 'goods_receipts';

    protected $fillable = [
        'branch_id',
        'grn_no',
        'po_id',
        'gate_log_id',
        'supplier_id',
        'received_at',
        'status',
        'storekeeper_id',
        'supervisor_id',
        'is_unordered',
        'deviation_id',
        'requires_supervisor_signoff',
        'empties_received',
        'empties_returned',
        'empties_balance',
        'counted_at',
        'compared_at',
        'signed_at',
        'posted_at',
        'client_uuid',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'immutable_datetime',
            'is_unordered' => 'boolean',
            'requires_supervisor_signoff' => 'boolean',
            'empties_received' => 'array',
            'empties_returned' => 'array',
            'empties_balance' => 'array',
            'counted_at' => 'immutable_datetime',
            'compared_at' => 'immutable_datetime',
            'signed_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<GateLog, $this>
     */
    public function gateLog(): BelongsTo
    {
        return $this->belongsTo(GateLog::class, 'gate_log_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function storekeeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'storekeeper_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /**
     * @return HasMany<GoodsReceiptLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class, 'goods_receipt_id');
    }

    /**
     * @return MorphMany<DocumentSignoff, $this>
     */
    public function signoffs(): MorphMany
    {
        return $this->morphMany(DocumentSignoff::class, 'document');
    }

    public function printTemplate(): string
    {
        return 'documents::prints.goods-receipt';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        $this->loadMissing(['lines', 'gateLog', 'storekeeper', 'supervisor', 'signoffs']);

        return [
            'grn_no' => $this->grn_no,
            'branch_id' => $this->branch_id,
            'po_id' => $this->po_id,
            'gate_log_no' => $this->gateLog->gate_log_no,
            'truck_plate' => $this->gateLog->truck_plate,
            'received_at' => $this->received_at->toIso8601String(),
            'status' => $this->status,
            'is_unordered' => $this->is_unordered,
            'storekeeper' => $this->storekeeper->name,
            'supervisor' => $this->supervisor?->name,
            'lines' => $this->lines->toArray(),
            'empties_balance' => $this->empties_balance,
            'signoffs' => $this->signoffs->toArray(),
        ];
    }
}
