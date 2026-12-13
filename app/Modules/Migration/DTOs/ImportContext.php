<?php

namespace App\Modules\Migration\DTOs;

final readonly class ImportContext
{
    public function __construct(
        public int $runId,
        public ?int $branchId,
        public ?int $userId,
        public string $mode,
    ) {}
}
