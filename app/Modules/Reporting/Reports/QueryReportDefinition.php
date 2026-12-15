<?php

namespace App\Modules\Reporting\Reports;

use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use Closure;

class QueryReportDefinition implements ReportDefinition
{
    /**
     * @param  list<ReportColumn>  $columns
     * @param  Closure(ReportFilters): list<array<string, mixed>>  $queryCallback
     * @param  null|Closure(list<array<string, mixed>>, ReportFilters): array<string, mixed>  $summaryCallback
     */
    public function __construct(
        private readonly string $key,
        private readonly string $title,
        private readonly string $permission,
        private readonly array $columns,
        private readonly Closure $queryCallback,
        private readonly ?Closure $summaryCallback = null,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function permission(): string
    {
        return $this->permission;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function query(ReportFilters $filters): array
    {
        return ($this->queryCallback)($filters);
    }

    public function summary(array $rows, ReportFilters $filters): array
    {
        if ($this->summaryCallback !== null) {
            return ($this->summaryCallback)($rows, $filters);
        }

        return ['row_count' => count($rows)];
    }

    public function isHeavy(ReportFilters $filters): bool
    {
        return $filters->dateSpanDays() > 93;
    }
}
