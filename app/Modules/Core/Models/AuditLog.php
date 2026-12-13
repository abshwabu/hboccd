<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only audit log (also protected at the database level by UPDATE/DELETE triggers).
 *
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $user_id
 * @property CarbonImmutable $occurred_at
 * @property string|null $ip
 * @property string|null $device
 * @property string $action
 * @property string $auditable_type
 * @property int $auditable_id
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property bool $is_late_entry
 * @property string|null $late_entry_reason
 * @property string|null $manual_document_no
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $fillable = [
        'branch_id',
        'user_id',
        'occurred_at',
        'ip',
        'device',
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'is_late_entry',
        'late_entry_reason',
        'manual_document_no',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('branch', static function (Builder $builder): void {
            if (! function_exists('app') || ! app()->bound(BranchContextContract::class)) {
                return;
            }

            $context = app(BranchContextContract::class);
            if ($context->isConsolidated()) {
                return;
            }

            $branchId = $context->currentBranchId();
            if ($branchId !== null) {
                $builder->where('audit_logs.branch_id', $branchId);
            }
        });

        static::updating(static function (): never {
            throw new ImmutableDocumentException('Audit logs are append-only and cannot be modified.');
        });

        static::deleting(static function (): never {
            throw new ImmutableDocumentException('Audit logs are append-only and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'user_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'auditable_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'is_late_entry' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
