<?php

namespace App\Modules\Migration\Services;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use InvalidArgumentException;

class ImportRegistry implements ImportRegistryContract
{
    /** @var array<string, ImportDefinition> */
    private array $definitions = [];

    public function register(ImportDefinition $definition): void
    {
        $this->definitions[$definition->type()] = $definition;
    }

    public function get(string $type): ImportDefinition
    {
        if (! isset($this->definitions[$type])) {
            throw new InvalidArgumentException("Unknown import definition [{$type}].");
        }

        return $this->definitions[$type];
    }

    public function has(string $type): bool
    {
        return isset($this->definitions[$type]);
    }

    /**
     * @return array<string, ImportDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }
}
