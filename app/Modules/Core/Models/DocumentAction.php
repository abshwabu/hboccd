<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only ledger of controlled document actions linked by chain_key for SoD enforcement.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $chain_key
 * @property string $document_type
 * @property int $document_id
 * @property string $action_key
 * @property int $user_id
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $performed_at
 */
class DocumentAction extends Model
{
    public $timestamps = false;

    protected $table = 'document_actions';

    protected $fillable = [
        'branch_id',
        'chain_key',
        'document_type',
        'document_id',
        'action_key',
        'user_id',
        'metadata',
        'performed_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new ImmutableDocumentException('Document actions ledger is append-only and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new ImmutableDocumentException('Document actions ledger is append-only and cannot be deleted.');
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
            'user_id' => 'integer',
            'metadata' => 'array',
            'performed_at' => 'immutable_datetime',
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
