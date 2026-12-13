<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only record linking a reversed posted document to its reversal metadata and counter-document.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $document_type
 * @property int $document_id
 * @property string|null $reversal_document_type
 * @property int|null $reversal_document_id
 * @property string $reason
 * @property int $reversed_by
 * @property int|null $approved_by
 * @property CarbonImmutable $reversed_at
 */
class DocumentReversal extends Model
{
    use BelongsToBranch;

    protected $table = 'document_reversals';

    protected $fillable = [
        'branch_id',
        'document_type',
        'document_id',
        'reversal_document_type',
        'reversal_document_id',
        'reason',
        'reversed_by',
        'approved_by',
        'reversed_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new ImmutableDocumentException('Document reversal records are append-only and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new ImmutableDocumentException('Document reversal records are append-only and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'document_id' => 'integer',
            'reversal_document_id' => 'integer',
            'reversed_by' => 'integer',
            'approved_by' => 'integer',
            'reversed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function document(): MorphTo
    {
        return $this->morphTo('document', 'document_type', 'document_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reversedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
