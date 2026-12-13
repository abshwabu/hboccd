<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use App\Modules\Core\Exceptions\ConsolidatedModeWriteException;

interface BranchContextContract
{
    public function currentBranchId(): ?int;

    public function isConsolidated(): bool;

    public function setBranch(int $branchId): void;

    public function setConsolidated(): void;

    public function clear(): void;

    public function resolveForUser(User $user): void;

    /**
     * @throws ConsolidatedModeWriteException
     */
    public function assertWritable(): void;
}
