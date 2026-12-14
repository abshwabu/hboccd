<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\FefoOverride;
use Carbon\CarbonInterface;

interface FefoGuardContract
{
    /**
     * Assert that releasing $batchId does not bypass an older available batch of the same SKU.
     * If an older available batch exists, a supervisor with `warehouse.stock.approve` permission
     * and a non-empty override reason is required; the override is recorded and audited.
     */
    public function assertRelease(
        int $branchId,
        int $batchId,
        int $qtyUnits,
        ?User $supervisor = null,
        ?string $overrideReason = null,
        ?string $documentType = null,
        ?int $documentId = null,
        ?CarbonInterface $asOf = null,
    ): ?FefoOverride;

    /**
     * Compute FEFO compliance KPI for a branch over a date range.
     *
     * @return array{total_releases: int, override_count: int, compliance_pct: string}
     */
    public function complianceSummary(int $branchId, CarbonInterface $from, CarbonInterface $to): array;
}
