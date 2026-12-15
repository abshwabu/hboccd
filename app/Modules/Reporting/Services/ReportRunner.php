<?php

namespace App\Modules\Reporting\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\DTOs\ReportResult;
use App\Modules\Reporting\Exports\ReportArrayExport;
use App\Modules\Reporting\Jobs\GenerateHeavyReportJob;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class ReportRunner implements ReportRunnerContract
{
    public const int HEAVY_DATE_SPAN_DAYS = 93;

    public function __construct(
        private readonly ReportRegistryContract $registry,
        private readonly AccessServiceContract $access,
        private readonly BranchContextContract $branchContext,
    ) {}

    public function run(string $reportKey, ReportFilters $filters, User $actor): ReportResult
    {
        $definition = $this->registry->get($reportKey);

        $effectiveFilters = $this->resolveBranchScope($filters, $definition->permission(), $actor);
        $effectiveBranchId = $effectiveFilters->consolidated ? null : $effectiveFilters->branchId;

        if (! $this->access->can($actor, $definition->permission(), $effectiveBranchId)) {
            throw new AuthorizationException("You do not have permission [{$definition->permission()}] to run report [{$reportKey}].");
        }

        $canViewCost = $this->access->can($actor, 'reporting.reports.view_cost', $effectiveBranchId);

        $allColumns = $definition->columns();
        $visibleColumns = [];
        $hiddenKeys = [];

        foreach ($allColumns as $column) {
            if ($column->requiresCostPermission && ! $canViewCost) {
                $hiddenKeys[] = $column->key;

                continue;
            }
            $visibleColumns[] = $column;
        }

        $rows = $definition->query($effectiveFilters);
        $summary = $definition->summary($rows, $effectiveFilters);

        if ($hiddenKeys !== []) {
            $rows = array_map(
                static function (array $row) use ($hiddenKeys): array {
                    foreach ($hiddenKeys as $key) {
                        unset($row[$key]);
                    }

                    return $row;
                },
                $rows,
            );

            foreach ($hiddenKeys as $key) {
                unset($summary[$key]);
            }
        }

        if ($effectiveFilters->sortBy !== null) {
            $sortKey = $effectiveFilters->sortBy;
            $sortableKeys = array_map(
                static fn (ReportColumn $c): string => $c->key,
                array_filter($visibleColumns, static fn (ReportColumn $c): bool => $c->sortable),
            );

            if (in_array($sortKey, $sortableKeys, true)) {
                $desc = strtolower($effectiveFilters->sortDir) === 'desc';
                usort($rows, static function (array $a, array $b) use ($sortKey, $desc): int {
                    $va = $a[$sortKey] ?? '';
                    $vb = $b[$sortKey] ?? '';
                    $cmp = is_numeric($va) && is_numeric($vb)
                        ? ((float) $va <=> (float) $vb)
                        : strcmp((string) $va, (string) $vb);

                    return $desc ? -$cmp : $cmp;
                });
            }
        }

        return new ReportResult(
            reportKey: $definition->key(),
            title: $definition->title(),
            columns: $visibleColumns,
            rows: $rows,
            summary: $summary,
            consolidated: $effectiveFilters->consolidated,
            branchId: $effectiveBranchId,
            generatedAt: now()->toIso8601String(),
        );
    }

    public function exportExcel(ReportResult $result, string $disk = 'local'): string
    {
        $filename = sprintf('reports/%s-%s.xlsx', Str::slug($result->reportKey), now()->format('YmdHis').'-'.Str::lower(Str::random(6)));
        Excel::store(new ReportArrayExport($result), $filename, $disk);

        return $filename;
    }

    public function exportPdf(ReportResult $result, string $disk = 'local'): string
    {
        $filename = sprintf('reports/%s-%s.pdf', Str::slug($result->reportKey), now()->format('YmdHis').'-'.Str::lower(Str::random(6)));
        $pdf = Pdf::loadView('reports.pdf-layout', ['result' => $result])->setPaper('a4', 'landscape');
        Storage::disk($disk)->put($filename, $pdf->output());

        return $filename;
    }

    public function requestExport(string $reportKey, ReportFilters $filters, string $format, User $actor, string $disk = 'local'): array
    {
        $definition = $this->registry->get($reportKey);
        $effectiveFilters = $this->resolveBranchScope($filters, $definition->permission(), $actor);
        $effectiveBranchId = $effectiveFilters->consolidated ? null : $effectiveFilters->branchId;

        if (! $this->access->can($actor, 'reporting.reports.export', $effectiveBranchId)) {
            throw new AuthorizationException('You do not have permission to export reports.');
        }

        $isHeavy = $definition->isHeavy($effectiveFilters) || $effectiveFilters->dateSpanDays() > self::HEAVY_DATE_SPAN_DAYS;

        if ($isHeavy) {
            GenerateHeavyReportJob::dispatch($reportKey, $effectiveFilters, $format, $actor->id, $disk);

            return ['queued' => true, 'path' => null];
        }

        $result = $this->run($reportKey, $effectiveFilters, $actor);
        $path = $format === 'pdf'
            ? $this->exportPdf($result, $disk)
            : $this->exportExcel($result, $disk);

        return ['queued' => false, 'path' => $path];
    }

    private function resolveBranchScope(ReportFilters $filters, string $permission, User $actor): ReportFilters
    {
        if ($filters->consolidated) {
            $hasGlobalScope = DB::table('role_assignments')
                ->where('user_id', $actor->id)
                ->whereNull('branch_id')
                ->exists();

            if (! $hasGlobalScope || ! $this->access->can($actor, $permission, null)) {
                throw new AuthorizationException('Consolidated cross-branch reporting is restricted to authorized multi-branch roles.');
            }

            return $filters->withBranch(null, true);
        }

        $branchId = $filters->branchId ?? $this->branchContext->currentBranchId();

        return $filters->withBranch($branchId, false);
    }
}
