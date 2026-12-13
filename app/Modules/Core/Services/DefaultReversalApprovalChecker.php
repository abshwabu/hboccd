<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\ReversalApprovalCheckerContract;
use App\Modules\Core\Contracts\SettingsContract;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class DefaultReversalApprovalChecker implements ReversalApprovalCheckerContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SettingsContract $settings,
    ) {}

    public function requiresSupervisorApproval(Model $document, User $user): bool
    {
        if (method_exists($document, 'requiresSupervisorApprovalForReversal') && $document->requiresSupervisorApprovalForReversal() === true) {
            return true;
        }

        $branchId = $document->getAttribute('branch_id');
        $resolvedBranchId = is_numeric($branchId) ? (int) $branchId : null;

        try {
            return (bool) $this->settings->get('reversal_requires_supervisor_approval', $resolvedBranchId);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function assertApproved(Model $document, User $user, ?User $approver = null): void
    {
        if (! $this->requiresSupervisorApproval($document, $user)) {
            return;
        }

        if ($approver === null) {
            throw new AuthorizationException('Supervisor approval is required to reverse this posted document.');
        }

        if ($approver->id === $user->id) {
            throw new AuthorizationException('Separation of duties violation: the reversing user cannot self-approve.');
        }

        $branchId = $document->getAttribute('branch_id');
        $resolvedBranchId = is_numeric($branchId) ? (int) $branchId : null;
        $approvePermission = method_exists($document, 'approvalPermission')
            ? (string) $document->approvalPermission()
            : 'core.documents.approve';

        if (! $this->access->can($approver, $approvePermission, $resolvedBranchId)) {
            throw new AuthorizationException("Approver lacks [{$approvePermission}] permission for this branch.");
        }
    }
}
