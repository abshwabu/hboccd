<?php

namespace App\Support\Concerns;

use App\Modules\Core\Contracts\BranchContextContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Branch scoping and consolidated-mode read-only guard for transactional models.
 *
 * @mixin Model
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder): void {
            $context = self::resolveBranchContext();

            if ($context === null || $context->isConsolidated()) {
                return;
            }

            $branchId = $context->currentBranchId();

            if ($branchId !== null) {
                /** @var self $model */
                $model = $builder->getModel();
                $builder->where($model->getQualifiedBranchColumn(), $branchId);
            }
        });

        static::creating(function (Model $model): void {
            $context = self::resolveBranchContext();

            if ($context === null) {
                return;
            }

            $context->assertWritable();

            /** @var self $model */
            if ($model->getAttribute($model->getBranchColumn()) === null && $context->currentBranchId() !== null) {
                $model->setAttribute($model->getBranchColumn(), $context->currentBranchId());
            }
        });

        static::updating(function (): void {
            self::resolveBranchContext()?->assertWritable();
        });

        static::deleting(function (): void {
            self::resolveBranchContext()?->assertWritable();
        });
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
        return $query->withoutGlobalScope('branch')
            ->where($this->getQualifiedBranchColumn(), $branchId);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutBranchScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('branch');
    }

    private static function resolveBranchContext(): ?BranchContextContract
    {
        if (! function_exists('app') || ! app()->bound(BranchContextContract::class)) {
            return null;
        }

        return app(BranchContextContract::class);
    }
}
