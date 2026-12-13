<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Core\Exceptions\SodViolation;
use App\Modules\Core\Models\DocumentAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class SeparationOfDutiesService implements SeparationOfDutiesContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly BranchContextContract $branchContext,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     *
     * @throws SodViolation
     */
    public function assert(User $user, string $actionKey, string $chainKey, array $context = []): void
    {
        $branchId = isset($context['branch_id']) && is_numeric($context['branch_id'])
            ? (int) $context['branch_id']
            : $this->branchContext->currentBranchId();

        $this->assertRoleRestrictions($user, $actionKey, $chainKey, $branchId);
        $this->assertForbiddenPairs($user, $actionKey, $chainKey, $branchId, $context);
        $this->assertPickerNotSoleCounter($user, $actionKey, $chainKey, $context);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        User $user,
        string $actionKey,
        string $chainKey,
        Model $document,
        array $metadata = [],
    ): DocumentAction {
        $docBranch = $document->getAttribute('branch_id');
        $branchId = is_numeric($docBranch) ? (int) $docBranch : $this->branchContext->currentBranchId();

        /** @var DocumentAction $action */
        $action = DocumentAction::query()->create([
            'branch_id' => $branchId,
            'chain_key' => $chainKey,
            'document_type' => $document->getMorphClass(),
            'document_id' => (int) $document->getKey(),
            'action_key' => $actionKey,
            'user_id' => $user->id,
            'metadata' => $metadata !== [] ? $metadata : null,
            'performed_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ]);

        return $action;
    }

    /**
     * @param  array<string, mixed>  $context
     *
     * @throws SodViolation
     */
    public function assertAndRecord(
        User $user,
        string $actionKey,
        string $chainKey,
        Model $document,
        array $context = [],
    ): DocumentAction {
        $docBranch = $document->getAttribute('branch_id');
        if (! array_key_exists('branch_id', $context) && is_numeric($docBranch)) {
            $context['branch_id'] = (int) $docBranch;
        }

        $this->assert($user, $actionKey, $chainKey, $context);

        return $this->record($user, $actionKey, $chainKey, $document, $context);
    }

    private function assertRoleRestrictions(User $user, string $actionKey, string $chainKey, ?int $branchId): void
    {
        /** @var array<string, array{roles: list<string>, rule: int, message: string}> $forbiddenRoles */
        $forbiddenRoles = config('sod.forbidden_roles', []);

        if (! array_key_exists($actionKey, $forbiddenRoles)) {
            return;
        }

        $restriction = $forbiddenRoles[$actionKey];

        if ($this->access->hasRole($user, $restriction['roles'], $branchId)) {
            throw new SodViolation(
                message: $restriction['message'],
                ruleNumber: $restriction['rule'],
                actionKey: $actionKey,
                chainKey: $chainKey,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function assertForbiddenPairs(
        User $user,
        string $actionKey,
        string $chainKey,
        ?int $branchId,
        array $context,
    ): void {
        /** @var array<string, array<string, array{rule: int, message: string}>> $pairs */
        $pairs = config('sod.forbidden_pairs', []);

        if (! array_key_exists($actionKey, $pairs)) {
            return;
        }

        $conflicts = $pairs[$actionKey];
        $priorActions = DocumentAction::query()
            ->where('chain_key', $chainKey)
            ->where('user_id', $user->id)
            ->whereIn('action_key', array_keys($conflicts))
            ->pluck('action_key')
            ->all();

        foreach ($priorActions as $priorAction) {
            if (! is_string($priorAction) || ! array_key_exists($priorAction, $conflicts)) {
                continue;
            }

            // Rule 2 narrow exception: unordered receipt flagged and approved by a distinct General Manager.
            if (
                $actionKey === SodActions::GRN_CREATE
                && $priorAction === SodActions::PO_PREPARE
                && $this->isApprovedUnorderedReceiptException($user, $branchId, $context)
            ) {
                continue;
            }

            $violation = $conflicts[$priorAction];

            throw new SodViolation(
                message: $violation['message'],
                ruleNumber: $violation['rule'],
                actionKey: $actionKey,
                chainKey: $chainKey,
                conflictingAction: $priorAction,
            );
        }
    }

    /**
     * Rule 5: A picker is never the sole counter on a chain.
     *
     * @param  array<string, mixed>  $context
     */
    private function assertPickerNotSoleCounter(
        User $user,
        string $actionKey,
        string $chainKey,
        array $context,
    ): void {
        if ($actionKey !== SodActions::PICK_COUNT) {
            return;
        }

        $wasPicker = DocumentAction::query()
            ->where('chain_key', $chainKey)
            ->where('user_id', $user->id)
            ->where('action_key', SodActions::PICK_PERFORM)
            ->exists();

        if (! $wasPicker) {
            return;
        }

        $coCounterId = isset($context['co_counter_id']) && is_numeric($context['co_counter_id'])
            ? (int) $context['co_counter_id']
            : null;

        if ($coCounterId !== null && $coCounterId !== $user->id) {
            return;
        }

        $otherCounterExists = DocumentAction::query()
            ->where('chain_key', $chainKey)
            ->where('action_key', SodActions::PICK_COUNT)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if (! $otherCounterExists) {
            throw new SodViolation(
                message: 'SoD Rule 5: The picker can never be the sole counter.',
                ruleNumber: 5,
                actionKey: $actionKey,
                chainKey: $chainKey,
                conflictingAction: SodActions::PICK_PERFORM,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function isApprovedUnorderedReceiptException(User $user, ?int $branchId, array $context): bool
    {
        if (($context['unordered_receipt'] ?? false) !== true) {
            return false;
        }

        $gmApprover = $context['gm_approver'] ?? null;

        if (! $gmApprover instanceof User) {
            $gmId = $context['gm_approved_by'] ?? null;
            $gmApprover = is_numeric($gmId) ? User::query()->find((int) $gmId) : null;
        }

        if (! $gmApprover instanceof User || $gmApprover->id === $user->id) {
            return false;
        }

        return $this->access->hasRole(
            $gmApprover,
            ['Owner/General Manager', 'General Manager'],
            $branchId,
        );
    }
}
