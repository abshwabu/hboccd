<?php

namespace App\Modules\Reporting\DTOs;

final readonly class ReportResult
{
    /**
     * @param  list<ReportColumn>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public string $reportKey,
        public string $title,
        public array $columns,
        public array $rows,
        public array $summary,
        public bool $consolidated,
        public ?int $branchId,
        public string $generatedAt,
    ) {}
}
