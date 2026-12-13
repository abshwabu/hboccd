<?php

namespace App\Support\Concerns;

use App\Modules\Core\Contracts\AuditLoggerContract;
use Illuminate\Database\Eloquent\Model;

/**
 * Automatic model audit logging for created/updated/approved/posted/reversed lifecycle events.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(static function (Model $model): void {
            /** @var self $model */
            if (! $model->shouldAudit() || ! app()->bound(AuditLoggerContract::class)) {
                return;
            }

            $excluded = $model->auditExcludedAttributes();
            $newValues = array_diff_key($model->getAttributes(), array_flip($excluded));

            app(AuditLoggerContract::class)->record('created', $model, null, $newValues);
        });

        static::updated(static function (Model $model): void {
            /** @var self $model */
            if (! $model->shouldAudit() || ! app()->bound(AuditLoggerContract::class)) {
                return;
            }

            $excluded = array_flip($model->auditExcludedAttributes());
            $changes = array_diff_key($model->getChanges(), $excluded);

            if ($changes === []) {
                return;
            }

            $oldValues = [];
            foreach (array_keys($changes) as $key) {
                $oldValues[$key] = $model->getOriginal($key);
            }

            app(AuditLoggerContract::class)->record('updated', $model, $oldValues, $changes);
        });
    }

    /**
     * Lifecycle events recorded to the audit ledger.
     *
     * @return list<string>
     */
    public function auditableEvents(): array
    {
        return ['created', 'updated', 'approved', 'posted', 'reversed'];
    }

    /**
     * Attributes excluded from audit diff snapshots.
     *
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return ['updated_at'];
    }

    public function shouldAudit(): bool
    {
        return true;
    }
}
