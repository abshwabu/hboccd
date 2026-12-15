<?php

namespace App\Modules\Reporting\Contracts;

use App\Models\User;

interface ReportRegistryContract
{
    public function register(ReportDefinition $definition): void;

    public function get(string $key): ReportDefinition;

    /**
     * @return array<string, ReportDefinition>
     */
    public function all(): array;

    /**
     * @return array<string, ReportDefinition>
     */
    public function forUser(User $user, ?int $branchId = null): array;
}
