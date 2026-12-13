<?php

namespace App\Support\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Branch scoping contract for transactional models.
 *
 * Full global branch scope and automatic branch_id assignment are wired in Module 01 (Core).
 *
 * @mixin Model
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        // Global branch scope registration is activated in Module 01.
    }

    public function getBranchColumn(): string
    {
        return 'branch_id';
    }

    public function getQualifiedBranchColumn(): string
    {
        return $this->qualifyColumn($this->getBranchColumn());
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        return $query->where($this->getQualifiedBranchColumn(), $branchId);
    }
}
