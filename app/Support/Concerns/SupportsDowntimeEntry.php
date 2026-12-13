<?php

namespace App\Support\Concerns;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Downtime-mode backdating support with mandatory reason, manual document number, and audit logging.
 *
 * @mixin Model
 */
trait SupportsDowntimeEntry
{
    /**
     * @throws AuthorizationException
     */
    public function applyDowntimeEntry(
        CarbonInterface|string $occurredAt,
        string $lateEntryReason,
        string $manualDocumentNo,
        User $user,
    ): static {
        $reason = trim($lateEntryReason);
        $manualNo = trim($manualDocumentNo);

        if ($reason === '' || $manualNo === '') {
            throw new InvalidArgumentException('Both late_entry_reason and manual_document_no are required for downtime entries.');
        }

        $branchAttr = $this->getAttribute('branch_id');
        $branchId = is_numeric($branchAttr) ? (int) $branchAttr : null;

        if (! app(AccessServiceContract::class)->can($user, 'core.downtime.backdate', $branchId)) {
            throw new AuthorizationException('User lacks [core.downtime.backdate] permission to enter backdated downtime records.');
        }

        $timestamp = $occurredAt instanceof CarbonInterface
            ? CarbonImmutable::instance($occurredAt)->setTimezone('Africa/Addis_Ababa')
            : CarbonImmutable::parse($occurredAt, 'Africa/Addis_Ababa');

        $table = $this->getTable();
        if (Schema::hasColumn($table, 'occurred_at')) {
            $this->setAttribute('occurred_at', $timestamp);
        }
        if (Schema::hasColumn($table, 'late_entry_reason')) {
            $this->setAttribute('late_entry_reason', $reason);
        }
        if (Schema::hasColumn($table, 'manual_document_no')) {
            $this->setAttribute('manual_document_no', $manualNo);
        }

        $this->save();

        if (app()->bound(AuditLoggerContract::class)) {
            app(AuditLoggerContract::class)->record(
                action: 'late_entry',
                auditable: $this,
                oldValues: null,
                newValues: [
                    'occurred_at' => $timestamp->toIso8601String(),
                    'late_entry_reason' => $reason,
                    'manual_document_no' => $manualNo,
                ],
                actor: $user,
                meta: [
                    'is_late_entry' => true,
                    'late_entry_reason' => $reason,
                    'manual_document_no' => $manualNo,
                    'occurred_at' => $timestamp,
                ],
            );
        }

        return $this;
    }
}
