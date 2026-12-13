<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Exceptions\ConsolidatedModeWriteException;
use App\Modules\Core\Models\Branch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Session\Session;
use InvalidArgumentException;

class BranchContext implements BranchContextContract
{
    public const string SESSION_BRANCH_KEY = 'core.branch_id';

    public const string SESSION_CONSOLIDATED_KEY = 'core.branch_consolidated';

    private ?int $runtimeBranchId = null;

    private bool $runtimeConsolidated = false;

    private bool $runtimeOverride = false;

    public function __construct(private readonly Session $session) {}

    public function currentBranchId(): ?int
    {
        if ($this->runtimeOverride) {
            return $this->runtimeConsolidated ? null : $this->runtimeBranchId;
        }

        if ($this->isConsolidated()) {
            return null;
        }

        $branchId = $this->session->get(self::SESSION_BRANCH_KEY);

        return is_numeric($branchId) ? (int) $branchId : null;
    }

    public function currentBranch(): ?Branch
    {
        $branchId = $this->currentBranchId();

        if ($branchId === null) {
            return null;
        }

        return Branch::query()->find($branchId);
    }

    public function isConsolidated(): bool
    {
        if ($this->runtimeOverride) {
            return $this->runtimeConsolidated;
        }

        return (bool) $this->session->get(self::SESSION_CONSOLIDATED_KEY, false);
    }

    public function setBranch(int $branchId): void
    {
        $this->runtimeOverride = true;
        $this->runtimeConsolidated = false;
        $this->runtimeBranchId = $branchId;

        $this->session->put(self::SESSION_BRANCH_KEY, $branchId);
        $this->session->put(self::SESSION_CONSOLIDATED_KEY, false);
    }

    public function setConsolidated(): void
    {
        $this->runtimeOverride = true;
        $this->runtimeConsolidated = true;
        $this->runtimeBranchId = null;

        $this->session->forget(self::SESSION_BRANCH_KEY);
        $this->session->put(self::SESSION_CONSOLIDATED_KEY, true);
    }

    public function clear(): void
    {
        $this->runtimeOverride = false;
        $this->runtimeConsolidated = false;
        $this->runtimeBranchId = null;

        $this->session->forget([self::SESSION_BRANCH_KEY, self::SESSION_CONSOLIDATED_KEY]);
    }

    public function resolveForUser(User $user): void
    {
        if ($this->isConsolidated()) {
            if ($user->canSwitchBranches()) {
                return;
            }

            $this->clear();
        }

        $existingBranchId = $this->currentBranchId();

        if ($existingBranchId !== null && $this->userCanAccessBranch($user, $existingBranchId)) {
            return;
        }

        $defaultBranch = $user->defaultBranch();

        if ($defaultBranch !== null) {
            $this->setBranch($defaultBranch->id);

            return;
        }

        if ($user->canSwitchBranches()) {
            $firstActive = Branch::query()->active()->orderBy('id')->first();
            if ($firstActive !== null) {
                $this->setBranch($firstActive->id);
            }
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function switchToBranch(User $user, int $branchId): void
    {
        if (! $this->userCanAccessBranch($user, $branchId)) {
            throw new AuthorizationException('You are not authorized to switch to the selected branch.');
        }

        $branch = Branch::query()->active()->find($branchId);

        if ($branch === null) {
            throw new InvalidArgumentException("Active branch [{$branchId}] does not exist.");
        }

        $this->setBranch($branch->id);
    }

    /**
     * @throws AuthorizationException
     */
    public function switchToConsolidated(User $user): void
    {
        if (! $user->canSwitchBranches()) {
            throw new AuthorizationException('Only Owner and General Manager may switch to Consolidated mode.');
        }

        $this->setConsolidated();
    }

    public function assertWritable(): void
    {
        if ($this->isConsolidated()) {
            throw new ConsolidatedModeWriteException;
        }
    }

    private function userCanAccessBranch(User $user, int $branchId): bool
    {
        if ($user->canSwitchBranches()) {
            return Branch::query()->active()->whereKey($branchId)->exists();
        }

        return $user->branches()
            ->where('branches.id', $branchId)
            ->where('branches.is_active', true)
            ->exists();
    }
}
