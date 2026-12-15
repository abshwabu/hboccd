<?php

namespace App\Modules\Reporting\DTOs;

use Carbon\CarbonImmutable;

final readonly class ReportFilters
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?int $branchId = null,
        public bool $consolidated = false,
        public ?string $sortBy = null,
        public string $sortDir = 'asc',
        public array $extra = [],
    ) {}

    public function dateSpanDays(): int
    {
        if ($this->dateFrom === null || $this->dateTo === null) {
            return 0;
        }

        return (int) abs(CarbonImmutable::parse($this->dateFrom)->diffInDays(CarbonImmutable::parse($this->dateTo)));
    }

    public function withBranch(?int $branchId, bool $consolidated = false): self
    {
        return new self(
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            branchId: $branchId,
            consolidated: $consolidated,
            sortBy: $this->sortBy,
            sortDir: $this->sortDir,
            extra: $this->extra,
        );
    }
}
