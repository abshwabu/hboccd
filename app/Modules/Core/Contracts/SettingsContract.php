<?php

namespace App\Modules\Core\Contracts;

use Carbon\CarbonInterface;

interface SettingsContract
{
    public function get(string $key, ?int $branchId = null, CarbonInterface|string|null $date = null): mixed;

    public function set(
        string $key,
        mixed $value,
        ?int $branchId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?int $changedBy = null,
    ): void;
}
