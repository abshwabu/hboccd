<?php

namespace App\Modules\Reporting\DTOs;

final readonly class ReportColumn
{
    public function __construct(
        public string $key,
        public string $label,
        public string $type = 'string',
        public bool $requiresCostPermission = false,
        public bool $sortable = true,
        public ?string $drillDownRoute = null,
    ) {}
}
