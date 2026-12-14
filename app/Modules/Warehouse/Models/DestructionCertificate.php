<?php

namespace App\Modules\Warehouse\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Concerns\PostableDocument;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $cert_no
 * @property int $branch_id
 * @property string $reason
 * @property list<array{product_id: int, batch_id: int, location_id: int, qty_units: int, from_status?: string}> $lines
 * @property int|null $witness1_id
 * @property int|null $witness2_id
 * @property CarbonImmutable|null $signed_at
 * @property string $status
 * @property CarbonImmutable|null $posted_at
 * @property string|null $notes
 * @property-read User|null $witness1
 * @property-read User|null $witness2
 */
class DestructionCertificate extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;
    use PostableDocument;

    public const string REASON_EXPIRED = 'expired';

    public const string REASON_DAMAGED = 'damaged';

    public const string REASON_RECALLED = 'recalled';

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_SIGNED = 'signed';

    public const string STATUS_POSTED = 'posted';

    protected $table = 'destruction_certificates';

    protected $fillable = [
        'cert_no',
        'branch_id',
        'reason',
        'lines',
        'witness1_id',
        'witness2_id',
        'signed_at',
        'status',
        'posted_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'signed_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function witness1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'witness1_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function witness2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'witness2_id');
    }

    public function printTemplate(): string
    {
        return 'documents::prints.destruction-certificate';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        return [
            'cert_no' => $this->cert_no,
            'branch_id' => $this->branch_id,
            'reason' => $this->reason,
            'lines' => $this->lines,
            'witness1' => $this->witness1?->name,
            'witness2' => $this->witness2?->name,
            'signed_at' => $this->signed_at?->toIso8601String(),
            'status' => $this->status,
        ];
    }
}
