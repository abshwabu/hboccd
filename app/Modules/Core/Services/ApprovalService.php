<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\ApprovalServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Events\ApprovalCompleted;
use App\Modules\Core\Events\ApprovalRequested;
use App\Modules\Core\Exceptions\ApprovalRequiredException;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalRule;
use App\Modules\Core\Models\ApprovalStep;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Notifications\ApprovalStepAssignedNotification;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

class ApprovalService implements ApprovalServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly BranchContextContract $branchContext,
    ) {}

    public function request(
        Model $document,
        BigDecimal|int|string $value,
        ?User $requestedBy = null,
        ?string $documentType = null,
    ): ?ApprovalRequest {
        $this->branchContext->assertWritable();

        $amount = Rounding::money($value);
        $branchId = $this->resolveBranchId($document);
        $docType = $documentType
            ?? (method_exists($document, 'approvalDocumentType')
                ? (string) $document->approvalDocumentType()
                : $document->getMorphClass());

        $rule = $this->matchRule($docType, $branchId, $amount);

        if ($rule === null) {
            return null;
        }

        $requesterId = $requestedBy !== null
            ? $requestedBy->id
            : (is_numeric(auth()->id()) ? (int) auth()->id() : null);

        if ($requesterId === null) {
            throw new InvalidArgumentException('A requesting user is required to create an approval request.');
        }

        return DB::transaction(function () use ($document, $branchId, $rule, $amount, $requesterId): ApprovalRequest {
            /** @var ApprovalRequest $request */
            $request = ApprovalRequest::query()->create([
                'branch_id' => $branchId,
                'approvable_type' => $document->getMorphClass(),
                'approvable_id' => (int) $document->getKey(),
                'approval_rule_id' => $rule->id,
                'value' => (string) $amount,
                'status' => 'pending',
                'requested_by' => $requesterId,
            ]);

            $firstStep = null;

            foreach ($rule->steps as $index => $roleKey) {
                /** @var ApprovalStep $step */
                $step = ApprovalStep::query()->create([
                    'request_id' => $request->id,
                    'sequence' => $index + 1,
                    'role_key' => $roleKey,
                    'status' => 'pending',
                ]);

                if ($firstStep === null) {
                    $firstStep = $step;
                }
            }

            ApprovalRequested::dispatch(
                $branchId,
                $requesterId,
                $document->getMorphClass(),
                (int) $document->getKey(),
                $request->id,
                (string) $amount,
            );

            if ($firstStep !== null) {
                $this->notifyApprovers($request, $firstStep);
            }

            return $request->load('steps');
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function approve(ApprovalStep $step, User $user, ?string $comment = null): ApprovalRequest
    {
        return DB::transaction(function () use ($step, $user, $comment): ApprovalRequest {
            /** @var ApprovalRequest $request */
            $request = ApprovalRequest::query()
                ->withoutGlobalScope('branch')
                ->whereKey($step->request_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanActOnStep($request, $step, $user);

            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $step->forceFill([
                'status' => 'approved',
                'acted_by' => $user->id,
                'acted_at' => $now,
                'comment' => $comment,
            ])->save();

            $nextStep = $request->currentPendingStep();

            if ($nextStep !== null) {
                $this->notifyApprovers($request, $nextStep);
            } else {
                $request->forceFill([
                    'status' => 'approved',
                    'completed_at' => $now,
                ])->save();

                ApprovalCompleted::dispatch(
                    $request->branch_id,
                    $user->id,
                    $request->approvable_type,
                    $request->approvable_id,
                    $request->id,
                    'approved',
                    $comment,
                );
            }

            return $request->fresh(['steps']) ?? $request;
        });
    }

    /**
     * @throws AuthorizationException
     */
    public function reject(ApprovalStep $step, User $user, string $comment): ApprovalRequest
    {
        $trimmed = trim($comment);
        if ($trimmed === '') {
            throw new InvalidArgumentException('A rejection comment is required.');
        }

        return DB::transaction(function () use ($step, $user, $trimmed): ApprovalRequest {
            /** @var ApprovalRequest $request */
            $request = ApprovalRequest::query()
                ->withoutGlobalScope('branch')
                ->whereKey($step->request_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanActOnStep($request, $step, $user);

            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $step->forceFill([
                'status' => 'rejected',
                'acted_by' => $user->id,
                'acted_at' => $now,
                'comment' => $trimmed,
            ])->save();

            ApprovalStep::query()
                ->where('request_id', $request->id)
                ->where('status', 'pending')
                ->update(['status' => 'skipped']);

            $request->forceFill([
                'status' => 'rejected',
                'completed_at' => $now,
            ])->save();

            ApprovalCompleted::dispatch(
                $request->branch_id,
                $user->id,
                $request->approvable_type,
                $request->approvable_id,
                $request->id,
                'rejected',
                $trimmed,
            );

            return $request->fresh(['steps']) ?? $request;
        });
    }

    public function assertApprovedForPosting(Model $document): void
    {
        if (! $document->exists) {
            return;
        }

        /** @var ApprovalRequest|null $latest */
        $latest = ApprovalRequest::query()
            ->withoutGlobalScope('branch')
            ->where('approvable_type', $document->getMorphClass())
            ->where('approvable_id', (int) $document->getKey())
            ->orderByDesc('id')
            ->first();

        if ($latest !== null && $latest->status !== 'approved') {
            throw new ApprovalRequiredException(
                "Document cannot be posted while its approval request is [{$latest->status}].",
            );
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function assertCanActOnStep(ApprovalRequest $request, ApprovalStep $step, User $user): void
    {
        if ($request->status !== 'pending') {
            throw new DomainException("Approval request #{$request->id} is already [{$request->status}].");
        }

        $current = $request->currentPendingStep();
        if ($current === null || $current->id !== $step->id) {
            throw new DomainException('Approval steps must be acted on in sequence.');
        }

        if ($request->requested_by === $user->id) {
            throw new AuthorizationException('Separation of duties violation: requester cannot approve or reject their own request.');
        }

        if (! $this->access->hasRole($user, $step->role_key, $request->branch_id)) {
            throw new AuthorizationException("User does not hold required approval role [{$step->role_key}] for this branch.");
        }
    }

    private function matchRule(string $documentType, int $branchId, BigDecimal $amount): ?ApprovalRule
    {
        $branchRule = $this->findMatchingRule($documentType, $branchId, $amount);

        if ($branchRule !== null) {
            return $branchRule;
        }

        return $this->findMatchingRule($documentType, null, $amount);
    }

    private function findMatchingRule(string $documentType, ?int $branchId, BigDecimal $amount): ?ApprovalRule
    {
        $query = ApprovalRule::query()
            ->where('document_type', $documentType)
            ->where('is_active', true)
            ->orderByDesc('min_value');

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        foreach ($query->get() as $rule) {
            $min = BigDecimal::of($rule->min_value);
            $max = $rule->max_value !== null ? BigDecimal::of($rule->max_value) : null;

            if ($amount->isGreaterThanOrEqualTo($min) && ($max === null || $amount->isLessThanOrEqualTo($max))) {
                return $rule;
            }
        }

        return null;
    }

    private function resolveBranchId(Model $document): int
    {
        $branchId = $document->getAttribute('branch_id') ?? $this->branchContext->currentBranchId();

        if (! is_numeric($branchId)) {
            throw new InvalidArgumentException('Document must have a branch_id to request approval.');
        }

        return (int) $branchId;
    }

    private function notifyApprovers(ApprovalRequest $request, ApprovalStep $step): void
    {
        $role = Role::query()->where('name', $step->role_key)->first();
        if ($role === null) {
            return;
        }

        $userIds = RoleAssignment::query()
            ->where('role_id', $role->id)
            ->where(static function (Builder $query) use ($request): void {
                $query->whereNull('branch_id')
                    ->orWhere('branch_id', $request->branch_id);
            })
            ->where('user_id', '!=', $request->requested_by)
            ->pluck('user_id');

        if ($userIds->isEmpty()) {
            return;
        }

        $approvers = User::query()
            ->whereIn('id', $userIds)
            ->where('is_active', true)
            ->get();

        if ($approvers->isNotEmpty()) {
            Notification::send($approvers, new ApprovalStepAssignedNotification($request, $step));
        }
    }
}
