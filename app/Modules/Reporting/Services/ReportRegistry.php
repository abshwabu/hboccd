<?php

namespace App\Modules\Reporting\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use InvalidArgumentException;

class ReportRegistry implements ReportRegistryContract
{
    /** @var array<string, ReportDefinition> */
    private array $definitions = [];

    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    public function register(ReportDefinition $definition): void
    {
        $this->definitions[$definition->key()] = $definition;
    }

    public function get(string $key): ReportDefinition
    {
        if (! isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Report definition [{$key}] is not registered.");
        }

        return $this->definitions[$key];
    }

    public function all(): array
    {
        return $this->definitions;
    }

    public function forUser(User $user, ?int $branchId = null): array
    {
        return array_filter(
            $this->definitions,
            fn (ReportDefinition $def): bool => $this->access->can($user, $def->permission(), $branchId),
        );
    }
}
