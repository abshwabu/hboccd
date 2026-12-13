<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

interface ReversalApprovalCheckerContract
{
    public function requiresSupervisorApproval(Model $document, User $user): bool;

    /**
     * @throws AuthorizationException
     */
    public function assertApproved(Model $document, User $user, ?User $approver = null): void;
}
