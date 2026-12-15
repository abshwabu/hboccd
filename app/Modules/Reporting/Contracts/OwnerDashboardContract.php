<?php

namespace App\Modules\Reporting\Contracts;

interface OwnerDashboardContract
{
    /**
     * Build the full owner dashboard payload for a branch or consolidated (branchId = null).
     *
     * @return array{
     *     branch_id: ?int,
     *     date_from: string,
     *     date_to: string,
     *     previous_from: string,
     *     previous_to: string,
     *     sales_by_branch_and_channel: list<array{branch_code: string, channel: string, current_etb: string, previous_etb: string, delta_etb: string}>,
     *     cash_position: array{cash_etb: string, bank_etb: string, total_etb: string},
     *     stock_value_etb: string,
     *     receivables: array{total_etb: string, overdue_etb: string},
     *     empties_exposure: array{customer_cases: int, customer_etb: string, bottler_cases: int, bottler_etb: string},
     *     open_claims: array{count: int, total_etb: string},
     *     pending_approvals_and_exceptions: array{pending_approvals: int, open_deviations: int},
     *     kpi_tiles: list<array{metric_key: string, label: string, actual: string, target: string, unit: string, status: string}>,
     * }
     */
    public function summary(?int $branchId, string $dateFrom, string $dateTo): array;

    public function recordKpiSnapshot(
        int $branchId,
        string $period,
        string $metricKey,
        string $actualValue,
        string $targetValue,
        bool $higherIsBetter = true,
        string $unit = '%',
    ): void;
}
