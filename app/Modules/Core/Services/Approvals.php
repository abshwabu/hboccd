<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\ApprovalRequest;
use App\Modules\Core\Models\ApprovalStep;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * Static facade-style entrypoint (`Approvals::request(...)`, `Approvals::approve(...)`, `Approvals::reject(...)`).
 */
final class Approvals
{
    public static function request(
        Model $document,
        BigDecimal|int|string $value,
        ?User $requestedBy = null,
        ?string $documentType = null,
    ): ?ApprovalRequest {
        return app(ApprovalService::class)->request($document, $value, $requestedBy, $documentType);
    }

    public static function approve(ApprovalStep $step, User $user, ?string $comment = null): ApprovalRequest
    {
        return app(ApprovalService::class)->approve($step, $user, $comment);
    }

    public static function reject(ApprovalStep $step, User $user, string $comment): ApprovalRequest
    {
        return app(ApprovalService::class)->reject($step, $user, $comment);
    }

    public static function assertApprovedForPosting(Model $document): void
    {
        app(ApprovalService::class)->assertApprovedForPosting($document);
    }
}
