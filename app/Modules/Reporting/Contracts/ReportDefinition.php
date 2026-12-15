<?php

namespace App\Modules\Reporting\Contracts;

use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;

interface ReportDefinition
{
    public function key(): string;

    public function title(): string;

    public function permission(): string;

    /**
     * @return list<ReportColumn>
     */
    public function columns(): array;

    /**
     * Execute the read-optimised report query.
     *
     * @return list<array<string, mixed>>
     */
    public function query(ReportFilters $filters): array;

    /**
     * Compute totals / summary metrics for the returned rows.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function summary(array $rows, ReportFilters $filters): array;

    /**
     * Whether this report invocation exceeds the synchronous threshold and should run in a queued job.
     */
    public function isHeavy(ReportFilters $filters): bool;
}
