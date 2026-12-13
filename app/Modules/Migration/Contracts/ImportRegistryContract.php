<?php

namespace App\Modules\Migration\Contracts;

interface ImportRegistryContract
{
    public function register(ImportDefinition $definition): void;

    public function get(string $type): ImportDefinition;

    public function has(string $type): bool;

    /**
     * @return array<string, ImportDefinition>
     */
    public function all(): array;
}
