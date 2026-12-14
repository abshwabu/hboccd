<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Warehouse\Contracts\StockQueryServiceContract;
use App\Modules\Warehouse\Contracts\WarehouseAlertAndKpiServiceContract;
use App\Modules\Warehouse\Models\KpiSnapshot;
use App\Modules\Warehouse\Notifications\WarehouseAlertNotification;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class WarehouseAlertAndKpiService implements WarehouseAlertAndKpiServiceContract
{
    public function __construct(
        private readonly StockQueryServiceContract $queries,
        private readonly SettingsContract $settings,
        private readonly NotificationServiceContract $notifications,
    ) {}

    public function runNearExpiryAlerts(int $branchId, ?CarbonInterface $asOf = null): array
    {
        $rawThresholds = $this->settings->get('near_expiry_days', $branchId);
        $thresholds = is_array($rawThresholds) && $rawThresholds !== []
            ? array_values(array_map(static fn (mixed $d): int => (int) $d, $rawThresholds))
            : [30, 15];

        $byThreshold = [];
        $totalFlagged = 0;

        foreach ($thresholds as $days) {
            $rows = $this->queries->stockNearExpiry($days, $branchId, $asOf);
            $byThreshold[$days] = $rows;
            $totalFlagged += count($rows);
        }

        if ($totalFlagged > 0) {
            $recipients = $this->usersWithRoles($branchId, ['Sales Manager', 'Warehouse Manager/Supervisor']);
            if ($recipients->isNotEmpty()) {
                $summaryParts = [];
                foreach ($byThreshold as $days => $rows) {
                    $summaryParts[] = sprintf('%d batches within %d days', count($rows), $days);
                }

                $this->notifications->send(
                    $recipients,
                    new WarehouseAlertNotification(
                        title: 'Weekly Near-Expiry Stock List',
                        body: 'Near-expiry batches requiring sales push: '.implode(', ', $summaryParts).'.',
                        alertType: 'near_expiry',
                        data: ['branch_id' => $branchId, 'thresholds' => $thresholds, 'counts' => array_map('count', $byThreshold)],
                    ),
                );
            }
        }

        return $byThreshold;
    }

    public function runMonthlyLevelReview(int $branchId): array
    {
        $belowMin = $this->queries->belowMin($branchId);
        $aboveMax = $this->queries->aboveMax($branchId);

        if ($belowMin !== [] || $aboveMax !== []) {
            $recipients = $this->usersWithRoles($branchId, ['Operations Manager', 'Warehouse Manager/Supervisor']);
            if ($recipients->isNotEmpty()) {
                $this->notifications->send(
                    $recipients,
                    new WarehouseAlertNotification(
                        title: 'Monthly Low/Overstock Level Review',
                        body: sprintf('%d SKUs below minimum, %d SKUs above maximum.', count($belowMin), count($aboveMax)),
                        alertType: 'monthly_level_review',
                        data: ['branch_id' => $branchId, 'below_min_count' => count($belowMin), 'above_max_count' => count($aboveMax)],
                    ),
                );
            }
        }

        return [
            'below_min' => $belowMin,
            'above_max' => $aboveMax,
        ];
    }

    public function computeMonthlyKpis(int $branchId, string $yearMonth): array
    {
        $start = CarbonImmutable::parse($yearMonth.'-01', 'Africa/Addis_Ababa')->startOfMonth();
        $end = $start->endOfMonth();

        // 1. Count accuracy KPI: matched count lines (variance_units === 0) / total counted lines * 100
        $lineStats = DB::table('count_lines')
            ->join('count_sessions', 'count_sessions.id', '=', 'count_lines.session_id')
            ->where('count_sessions.branch_id', $branchId)
            ->whereBetween('count_sessions.planned_date', [$start->toDateString(), $end->toDateString()])
            ->whereNotNull('count_lines.variance_units')
            ->selectRaw('COUNT(*) as total_lines, SUM(CASE WHEN count_lines.variance_units = 0 THEN 1 ELSE 0 END) as matched_lines')
            ->first();

        $totalLines = (int) ($lineStats->total_lines ?? 0);
        $matchedLines = (int) ($lineStats->matched_lines ?? 0);

        $accuracyPct = $totalLines > 0
            ? BigDecimal::of($matchedLines)->multipliedBy(100)->dividedBy($totalLines, 4, RoundingMode::HalfUp)
            : BigDecimal::of('100.0000');

        /** @var KpiSnapshot $countAccuracy */
        $countAccuracy = KpiSnapshot::withoutGlobalScopes()->updateOrCreate(
            [
                'branch_id' => $branchId,
                'metric' => KpiSnapshot::METRIC_COUNT_ACCURACY_PCT,
                'period' => $yearMonth,
            ],
            [
                'value' => (string) $accuracyPct,
                'target' => '99.0000',
                'metadata' => [
                    'matched_lines' => $matchedLines,
                    'total_lines' => $totalLines,
                ],
            ],
        );

        // 2. Breakage rate KPI: breakage units (count_lines reason 'B' + damaged adjustments) / total received+issued units * 100
        $breakageUnits = (int) DB::table('count_lines')
            ->join('count_sessions', 'count_sessions.id', '=', 'count_lines.session_id')
            ->where('count_sessions.branch_id', $branchId)
            ->whereBetween('count_sessions.planned_date', [$start->toDateString(), $end->toDateString()])
            ->where('count_lines.reason_code', 'B')
            ->selectRaw('COALESCE(SUM(ABS(count_lines.variance_units)), 0) as units')
            ->value('units');

        $totalHandledUnits = (int) DB::table('stock_ledger')
            ->where('branch_id', $branchId)
            ->whereBetween('posted_at', [$start, $end])
            ->where('qty_delta_units', '>', 0)
            ->sum('qty_delta_units');

        $breakagePct = $totalHandledUnits > 0
            ? BigDecimal::of($breakageUnits)->multipliedBy(100)->dividedBy($totalHandledUnits, 4, RoundingMode::HalfUp)
            : BigDecimal::of('0.0000');

        /** @var KpiSnapshot $breakageRate */
        $breakageRate = KpiSnapshot::withoutGlobalScopes()->updateOrCreate(
            [
                'branch_id' => $branchId,
                'metric' => KpiSnapshot::METRIC_BREAKAGE_RATE_PCT,
                'period' => $yearMonth,
            ],
            [
                'value' => (string) $breakagePct,
                'target' => '0.5000',
                'metadata' => [
                    'breakage_units' => $breakageUnits,
                    'total_handled_units' => $totalHandledUnits,
                ],
            ],
        );

        return [
            'count_accuracy' => $countAccuracy,
            'breakage_rate' => $breakageRate,
        ];
    }

    /**
     * @param  list<string>  $roleNames
     * @return Collection<int, User>
     */
    private function usersWithRoles(int $branchId, array $roleNames)
    {
        $roleIds = DB::table('roles')->whereIn('name', $roleNames)->pluck('id')->all();
        if ($roleIds === []) {
            return User::query()->whereRaw('1 = 0')->get();
        }

        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->pluck('user_id')
            ->unique()
            ->all();

        return User::query()->whereIn('id', $userIds)->get();
    }
}
