<?php

namespace App\Support\Concerns;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\ApprovalServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Core\Contracts\ReversalApprovalCheckerContract;
use App\Modules\Core\Events\DocumentPosted;
use App\Modules\Core\Events\DocumentReversed;
use App\Modules\Core\Models\DocumentReversal;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Lifecycle and immutability enforcement for postable ERP documents (draft -> posted -> reversed).
 *
 * @mixin Model
 */
trait PostableDocument
{
    private bool $allowSystemStateTransition = false;

    public static function bootPostableDocument(): void
    {
        static::updating(static function (Model $model): void {
            /** @var self $model */
            if ($model->isAllowingSystemStateTransition()) {
                return;
            }

            $originalStatus = $model->getOriginal('status');
            $originalPostedAt = $model->getOriginal('posted_at');

            if (in_array($originalStatus, ['posted', 'reversed'], true) || $originalPostedAt !== null) {
                throw new ImmutableDocumentException('Posted or reversed documents are immutable and cannot be modified. Create a reversal instead.');
            }
        });

        static::deleting(static function (Model $model): void {
            /** @var self $model */
            if ($model->isImmutable()) {
                throw new ImmutableDocumentException('Posted or reversed documents are immutable and cannot be deleted. Create a reversal instead.');
            }
        });
    }

    public function isDraft(): bool
    {
        return ! $this->isImmutable();
    }

    public function isPosted(): bool
    {
        return $this->getAttribute('status') === 'posted'
            || $this->getAttribute('posted_at') !== null;
    }

    public function isReversed(): bool
    {
        return $this->getAttribute('status') === 'reversed'
            || $this->getAttribute('reversed_at') !== null;
    }

    public function isImmutable(): bool
    {
        return $this->isPosted() || $this->isReversed();
    }

    public function canBePosted(): bool
    {
        return ! $this->isImmutable();
    }

    public function isAllowingSystemStateTransition(): bool
    {
        return $this->allowSystemStateTransition;
    }

    public function documentPermissionPrefix(): string
    {
        return 'core.documents';
    }

    public function reversalPermission(): string
    {
        return $this->documentPermissionPrefix().'.reverse';
    }

    public function approvalPermission(): string
    {
        return $this->documentPermissionPrefix().'.approve';
    }

    public function requiresSupervisorApprovalForReversal(): bool
    {
        return false;
    }

    /**
     * Transition a draft document to posted status inside a transaction.
     */
    public function post(?User $user = null): static
    {
        if (! $this->canBePosted()) {
            throw new ImmutableDocumentException('Only draft documents can be posted.');
        }

        if (app()->bound(ApprovalServiceContract::class)) {
            app(ApprovalServiceContract::class)->assertApprovedForPosting($this);
        }

        $actorId = $user !== null ? $user->id : (is_numeric(auth()->id()) ? (int) auth()->id() : null);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        DB::transaction(function () use ($actorId, $now, $user): void {
            $this->allowSystemStateTransition = true;

            try {
                $this->setAttribute('status', 'posted');

                if ($this->hasDocumentColumn('posted_at')) {
                    $this->setAttribute('posted_at', $now);
                }

                if ($actorId !== null && $this->hasDocumentColumn('posted_by')) {
                    $this->setAttribute('posted_by', $actorId);
                }

                $this->save();
            } finally {
                $this->allowSystemStateTransition = false;
            }

            $branchId = $this->getAttribute('branch_id');
            $key = $this->getKey();

            DocumentPosted::dispatch(
                is_numeric($branchId) ? (int) $branchId : null,
                $actorId,
                $this->getMorphClass(),
                is_int($key) || is_string($key) ? $key : (string) $key,
            );

            if (app()->bound(AuditLoggerContract::class)) {
                app(AuditLoggerContract::class)->record('posted', $this, ['status' => 'draft'], ['status' => 'posted'], $user);
            }
        });

        return $this;
    }

    /**
     * Reverse a posted document, enforcing permission and optional supervisor approval,
     * and creating an append-only linked DocumentReversal record.
     *
     * @throws AuthorizationException
     */
    public function reverse(
        string $reason,
        User $user,
        ?User $approver = null,
        ?Model $reversalDocument = null,
    ): DocumentReversal {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new InvalidArgumentException('A reversal reason is required.');
        }

        if (! $this->isPosted() || $this->isReversed()) {
            throw new ImmutableDocumentException('Only posted documents that have not been reversed can be reversed.');
        }

        $branchId = $this->getAttribute('branch_id');
        $resolvedBranchId = is_numeric($branchId) ? (int) $branchId : null;

        if ($resolvedBranchId === null) {
            throw new InvalidArgumentException('Cannot reverse a document without a branch_id.');
        }

        $permission = $this->reversalPermission();
        if (! app(AccessServiceContract::class)->can($user, $permission, $resolvedBranchId)) {
            throw new AuthorizationException("User lacks [{$permission}] permission to reverse this document.");
        }

        app(ReversalApprovalCheckerContract::class)->assertApproved($this, $user, $approver);

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($trimmedReason, $user, $approver, $reversalDocument, $resolvedBranchId, $now): DocumentReversal {
            /** @var DocumentReversal $reversal */
            $reversal = DocumentReversal::query()->create([
                'branch_id' => $resolvedBranchId,
                'document_type' => $this->getMorphClass(),
                'document_id' => (int) $this->getKey(),
                'reversal_document_type' => $reversalDocument?->getMorphClass(),
                'reversal_document_id' => $reversalDocument !== null ? (int) $reversalDocument->getKey() : null,
                'reason' => $trimmedReason,
                'reversed_by' => $user->id,
                'approved_by' => $approver?->id,
                'reversed_at' => $now,
            ]);

            $this->allowSystemStateTransition = true;

            try {
                $this->setAttribute('status', 'reversed');

                if ($this->hasDocumentColumn('reversed_at')) {
                    $this->setAttribute('reversed_at', $now);
                }

                if ($this->hasDocumentColumn('reversed_by')) {
                    $this->setAttribute('reversed_by', $user->id);
                }

                $this->save();
            } finally {
                $this->allowSystemStateTransition = false;
            }

            $key = $this->getKey();

            DocumentReversed::dispatch(
                $resolvedBranchId,
                $user->id,
                $this->getMorphClass(),
                is_int($key) || is_string($key) ? $key : (string) $key,
                $reversal->id,
                $trimmedReason,
                $approver?->id,
            );

            if (app()->bound(AuditLoggerContract::class)) {
                app(AuditLoggerContract::class)->record(
                    'reversed',
                    $this,
                    ['status' => 'posted'],
                    ['status' => 'reversed', 'reason' => $trimmedReason, 'reversal_id' => $reversal->id],
                    $user,
                );
            }

            return $reversal;
        });
    }

    /**
     * @return MorphOne<DocumentReversal, $this>
     */
    public function reversal(): MorphOne
    {
        return $this->morphOne(DocumentReversal::class, 'document', 'document_type', 'document_id');
    }

    private function hasDocumentColumn(string $column): bool
    {
        return Schema::hasColumn($this->getTable(), $column);
    }
}
