<?php

namespace App\Modules\Reporting\Contracts;

use App\Models\User;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\DTOs\ReportResult;

interface ReportRunnerContract
{
    public function run(string $reportKey, ReportFilters $filters, User $actor): ReportResult;

    /**
     * Export a report result to Excel (.xlsx) via Maatwebsite Excel and return the stored file path.
     */
    public function exportExcel(ReportResult $result, string $disk = 'local'): string;

    /**
     * Export a report result to PDF via DomPDF (Module 17 layout) and return the stored file path.
     */
    public function exportPdf(ReportResult $result, string $disk = 'local'): string;

    /**
     * Run synchronously or queue a heavy report export job, notifying the user when ready.
     *
     * @return array{queued: bool, path: ?string}
     */
    public function requestExport(string $reportKey, ReportFilters $filters, string $format, User $actor, string $disk = 'local'): array;
}
