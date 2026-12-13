<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Models\AuditLog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class AuditLogger implements AuditLoggerContract
{
    public function __construct(private readonly BranchContextContract $branchContext) {}

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>  $meta
     */
    public function record(
        string $action,
        Model $auditable,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $actor = null,
        array $meta = [],
    ): AuditLog {
        $branchAttr = $auditable->getAttribute('branch_id');
        $branchId = is_numeric($branchAttr)
            ? (int) $branchAttr
            : $this->branchContext->currentBranchId();

        $userId = $actor !== null
            ? $actor->id
            : (is_numeric(auth()->id()) ? (int) auth()->id() : null);

        $occurredAt = $meta['occurred_at'] ?? CarbonImmutable::now('Africa/Addis_Ababa');
        if (! $occurredAt instanceof CarbonInterface) {
            $occurredAt = CarbonImmutable::now('Africa/Addis_Ababa');
        }

        $request = app()->bound('request') ? request() : null;

        /** @var AuditLog $log */
        $log = AuditLog::query()->create([
            'branch_id' => $branchId,
            'user_id' => $userId,
            'occurred_at' => $occurredAt,
            'ip' => $request?->ip(),
            'device' => $request !== null ? substr((string) $request->userAgent(), 0, 255) : null,
            'action' => $action,
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => (int) $auditable->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'is_late_entry' => (bool) ($meta['is_late_entry'] ?? false),
            'late_entry_reason' => is_string($meta['late_entry_reason'] ?? null) ? $meta['late_entry_reason'] : null,
            'manual_document_no' => is_string($meta['manual_document_no'] ?? null) ? $meta['manual_document_no'] : null,
        ]);

        return $log;
    }
}
