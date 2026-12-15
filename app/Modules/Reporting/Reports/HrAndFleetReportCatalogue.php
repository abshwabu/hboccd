<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Fleet\Contracts\FleetCostReportContract;
use App\Modules\Fleet\Contracts\MaintenanceServiceContract;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Support\Rounding;
use Illuminate\Support\Facades\DB;

class HrAndFleetReportCatalogue
{
    public static function register(ReportRegistryContract $registry): void
    {
        // 1. Payroll register
        $registry->register(new QueryReportDefinition(
            key: 'hr.payroll_register',
            title: 'Payroll Register',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('period', 'Period'),
                new ReportColumn('status', 'Status'),
                new ReportColumn('total_net', 'Total Net (ETB)', 'money'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('payroll_runs')->orderByDesc('period')->limit(100);
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'period' => (string) $r->period,
                    'status' => (string) $r->status,
                    'total_net' => (string) Rounding::money((string) ($r->total_net ?? '0')),
                ])->all();
            },
        ));

        // 2. Attendance and leave
        $registry->register(new QueryReportDefinition(
            key: 'hr.attendance_and_leave',
            title: 'Attendance & Leave Summary',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('status', 'Attendance Status'),
                new ReportColumn('records', 'Records', 'integer'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('attendance_records')
                    ->groupBy('status')
                    ->selectRaw('status, COUNT(*) as records');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'status' => (string) $r->status,
                    'records' => (int) $r->records,
                ])->all();
            },
        ));

        // 3. Licence expiry
        $registry->register(new QueryReportDefinition(
            key: 'hr.licence_expiry',
            title: 'Driver & Operator Licence Expiry',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('full_name', 'Employee'),
                new ReportColumn('licence_number', 'Licence No'),
                new ReportColumn('licence_expires_on', 'Expires On', 'date'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $q = DB::table('employees')->whereNotNull('licence_expires_on')->orderBy('licence_expires_on');
                if (! $f->consolidated && $f->branchId !== null) {
                    $q->where('branch_id', $f->branchId);
                }

                return $q->get()->map(static fn (object $r): array => [
                    'full_name' => (string) $r->full_name,
                    'licence_number' => (string) ($r->licence_number ?? ''),
                    'licence_expires_on' => (string) $r->licence_expires_on,
                ])->all();
            },
        ));

        // 4. Vehicle cost and fuel economy (consumes Module 15 FleetCostReportContract)
        $registry->register(new QueryReportDefinition(
            key: 'fleet.vehicle_cost_and_fuel',
            title: 'Vehicle Cost & Fuel Economy',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('plate', 'Plate'),
                new ReportColumn('distance_km', 'Distance (km)', 'integer'),
                new ReportColumn('litres_per_100km', 'L / 100km', 'decimal'),
                new ReportColumn('total_cost', 'Total Cost (ETB)', 'money', requiresCostPermission: true),
                new ReportColumn('cost_per_case', 'Cost / Case (ETB)', 'money', requiresCostPermission: true),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $period = $f->dateTo !== null ? substr($f->dateTo, 0, 7) : now()->format('Y-m');
                $branchIds = (! $f->consolidated && $f->branchId !== null)
                    ? [$f->branchId]
                    : DB::table('branches')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

                $rows = [];
                /** @var FleetCostReportContract $fleetCost */
                $fleetCost = app(FleetCostReportContract::class);
                foreach ($branchIds as $bid) {
                    $summary = $fleetCost->monthlySummary($bid, $period);
                    foreach ($summary['vehicles'] as $v) {
                        $rows[] = [
                            'plate' => $v['plate'],
                            'distance_km' => $v['distance_km'],
                            'litres_per_100km' => $v['litres_per_100km'],
                            'total_cost' => $v['total_cost'],
                            'cost_per_case' => $v['cost_per_case'],
                        ];
                    }
                }

                return $rows;
            },
        ));

        // 5. Maintenance due (consumes Module 15 MaintenanceServiceContract)
        $registry->register(new QueryReportDefinition(
            key: 'fleet.maintenance_due',
            title: 'Fleet Maintenance Due',
            permission: 'reporting.reports.view',
            columns: [
                new ReportColumn('plate', 'Plate'),
                new ReportColumn('task', 'Task'),
                new ReportColumn('reason', 'Due Reason'),
            ],
            queryCallback: static function (ReportFilters $f): array {
                $branchIds = (! $f->consolidated && $f->branchId !== null)
                    ? [$f->branchId]
                    : DB::table('branches')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

                $rows = [];
                /** @var MaintenanceServiceContract $mnt */
                $mnt = app(MaintenanceServiceContract::class);
                foreach ($branchIds as $bid) {
                    foreach ($mnt->dueSoonAlerts($bid) as $alert) {
                        $rows[] = [
                            'plate' => $alert['plate'],
                            'task' => $alert['task'],
                            'reason' => $alert['reason'],
                        ];
                    }
                }

                return $rows;
            },
        ));
    }
}
