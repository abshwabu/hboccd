<?php

namespace App\Modules\Reporting\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\DTOs\ReportResult;
use Filament\Pages\Page;

class ReportViewerPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Reports & Analytics';

    protected static ?string $slug = 'reports';

    protected static string $view = 'filament.pages.report-viewer';

    public ?string $reportKey = null;

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public bool $consolidated = false;

    public ?string $sortBy = null;

    public string $sortDir = 'asc';

    public function mount(): void
    {
        if ($this->dateFrom === null) {
            $this->dateFrom = now()->startOfMonth()->toDateString();
        }
        if ($this->dateTo === null) {
            $this->dateTo = now()->toDateString();
        }
        if ($this->reportKey === null) {
            $available = $this->getAvailableReportsProperty();
            $this->reportKey = array_key_first($available);
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'reporting.reports.view', $branchId);
    }

    /**
     * @return array<string, ReportDefinition>
     */
    public function getAvailableReportsProperty(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(ReportRegistryContract::class)->forUser($user, $branchId);
    }

    public function getResultProperty(): ?ReportResult
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->reportKey === null) {
            return null;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $filters = new ReportFilters(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            branchId: $this->consolidated ? null : $branchId,
            consolidated: $this->consolidated,
            sortBy: $this->sortBy,
            sortDir: $this->sortDir,
        );

        return app(ReportRunnerContract::class)->run($this->reportKey, $filters, $user);
    }

    /**
     * @return array{queued: bool, path: ?string}
     */
    public function exportReport(string $format = 'xlsx'): array
    {
        /** @var User $user */
        $user = auth()->user();
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $filters = new ReportFilters(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            branchId: $this->consolidated ? null : $branchId,
            consolidated: $this->consolidated,
            sortBy: $this->sortBy,
            sortDir: $this->sortDir,
        );

        return app(ReportRunnerContract::class)->requestExport((string) $this->reportKey, $filters, $format, $user);
    }
}
