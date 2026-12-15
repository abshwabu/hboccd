<?php

namespace App\Modules\Fleet\Contracts;

/**
 * Fleet cost read model exposed for Module 16 (Analytics & Executive Dashboards).
 */
interface FleetCostReportContract
{
    /**
     * Monthly fleet cost summary per vehicle and by channel (depot = 0 vehicle cost; van & delivery carry vehicle cost).
     *
     * @return array{
     *     branch_id: int,
     *     period: string,
     *     vehicles: list<array{
     *         vehicle_id: int,
     *         plate: string,
     *         distance_km: int,
     *         litres: string,
     *         litres_per_100km: string,
     *         fuel_cost: string,
     *         maintenance_cost: string,
     *         driver_cost: string,
     *         total_cost: string,
     *         trips_count: int,
     *         cases_delivered: int,
     *         cost_per_trip: string,
     *         cost_per_case: string,
     *     }>,
     *     channels: array{
     *         depot: array{vehicle_cost: string, cases_delivered: int, cost_per_case: string},
     *         van: array{vehicle_cost: string, cases_delivered: int, cost_per_case: string},
     *         delivery: array{vehicle_cost: string, cases_delivered: int, cost_per_case: string},
     *     },
     * }
     */
    public function monthlySummary(int $branchId, string $period): array;
}
