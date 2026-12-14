<?php

namespace App\Modules\Warehouse\Contracts;

use App\Modules\Warehouse\Models\KpiSnapshot;
use Carbon\CarbonInterface;

interface WarehouseAlertAndKpiServiceContract
{
    /**
     * Check near-expiry batches at each configured near_expiry_days threshold (default 30 & 15 days)
     * and send a weekly list notification to Sales Manager and Warehouse Supervisor.
     *
     * @return array<int, list<array<string, mixed>>> Keyed by threshold days
     */
    public function runNearExpiryAlerts(int $branchId, ?CarbonInterface $asOf = null): array;

    /**
     * Generate monthly low-stock and overstock review lists and notify Operations & Warehouse Managers.
     *
     * @return array{below_min: list<array<string, mixed>>, above_max: list<array<string, mixed>>}
     */
    public function runMonthlyLevelReview(int $branchId): array;

    /**
     * Compute monthly count accuracy KPI (matched lines / total lines * 100) and breakage rate KPI
     * and persist snapshots into kpi_snapshots for Module 16 dashboards.
     *
     * @return array{count_accuracy: KpiSnapshot, breakage_rate: KpiSnapshot}
     */
    public function computeMonthlyKpis(int $branchId, string $yearMonth): array;
}
