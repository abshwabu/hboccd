<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use App\Modules\Core\Exceptions\ApprovalRequiredException;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalStep;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

interface ApprovalServiceContract
{
    public function request(
        Model $document,
        BigDecimal|int|string $value,
        ?User $requestedBy = null,
        ?string $documentType = null,
    ): ?ApprovalRequest;

    public function approve(ApprovalStep $step, User $user, ?string $comment = null): ApprovalRequest;

    public function reject(ApprovalStep $step, User $user, string $comment): ApprovalRequest;

    /**
     * @throws ApprovalRequiredException
     */
    public function assertApprovedForPosting(Model $document): void;
}
