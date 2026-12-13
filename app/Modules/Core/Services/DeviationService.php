<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DeviationServiceContract;
use App\Modules\Core\Exceptions\DeviationRequiredException;
use App\Modules\Core\Models\DeviationLog;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class DeviationService implements DeviationServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly BranchContextContract $branchContext,
        private readonly AuditLoggerContract $auditLogger,
    ) {}

    public function request(string $process, string $reason, Model $document, ?User $requestedBy = null): DeviationLog
    {
        $this->branchContext->assertWritable();

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('A deviation reason is required.');
        }

        $branchAttr = $document->getAttribute('branch_id') ?? $this->branchContext->currentBranchId();
        if (! is_numeric($branchAttr)) {
            throw new InvalidArgumentException('A branch_id is required to log a deviation.');
        }

        $requesterId = $requestedBy !== null
            ? $requestedBy->id
            : (is_numeric(auth()->id()) ? (int) auth()->id() : null);

        if ($requesterId === null) {
            throw new InvalidArgumentException('A requesting user is required to log a deviation.');
        }

        /** @var DeviationLog $deviation */
        $deviation = DeviationLog::query()->create([
            'branch_id' => (int) $branchAttr,
            'process' => trim($process),
            'reason' => $trimmedReason,
            'status' => 'pending',
            'requested_by' => $requesterId,
            'document_type' => $document->getMorphClass(),
            'document_id' => (int) $document->getKey(),
        ]);

        return $deviation;
    }

    /**
     * @throws AuthorizationException
     */
    public function approve(DeviationLog $deviation, User $approver): DeviationLog
    {
        if ($deviation->requested_by === $approver->id) {
            throw new AuthorizationException('Separation of duties violation: deviation requester cannot self-approve.');
        }

        if (! $this->access->can($approver, 'core.deviations.approve', $deviation->branch_id)) {
            throw new AuthorizationException('Approver lacks [core.deviations.approve] permission.');
        }

        $deviation->forceFill([
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        $this->auditLogger->record('approved', $deviation, ['status' => 'pending'], ['status' => 'approved'], $approver);

        return $deviation;
    }

    /**
     * @throws AuthorizationException
     */
    public function reject(DeviationLog $deviation, User $approver): DeviationLog
    {
        if ($deviation->requested_by === $approver->id) {
            throw new AuthorizationException('Separation of duties violation: deviation requester cannot self-reject.');
        }

        if (! $this->access->can($approver, 'core.deviations.approve', $deviation->branch_id)) {
            throw new AuthorizationException('Approver lacks [core.deviations.approve] permission.');
        }

        $deviation->forceFill([
            'status' => 'rejected',
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        $this->auditLogger->record('rejected', $deviation, ['status' => 'pending'], ['status' => 'rejected'], $approver);

        return $deviation;
    }

    public function require(string $process, Model $document): DeviationLog
    {
        /** @var DeviationLog|null $approved */
        $approved = DeviationLog::query()
            ->withoutGlobalScope('branch')
            ->where('process', $process)
            ->where('document_type', $document->getMorphClass())
            ->where('document_id', (int) $document->getKey())
            ->where('status', 'approved')
            ->orderByDesc('approved_at')
            ->first();

        if ($approved === null) {
            throw new DeviationRequiredException(
                "An approved deviation for [{$process}] is required before proceeding.",
            );
        }

        return $approved;
    }
}
