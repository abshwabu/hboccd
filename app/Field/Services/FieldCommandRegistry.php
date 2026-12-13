<?php

namespace App\Field\Services;

use App\Field\Contracts\FieldCommandHandler;
use App\Models\User;
use DomainException;

class FieldCommandRegistry
{
    /**
     * @var array<string, FieldCommandHandler>
     */
    private array $handlers = [];

    public function register(string $type, FieldCommandHandler $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->handlers);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function dispatch(string $type, User $user, array $payload): array
    {
        if (! $this->has($type)) {
            throw new DomainException("Unsupported command type [{$type}].");
        }

        return $this->handlers[$type]->handle($user, $payload);
    }

    /**
     * @return list<string>
     */
    public function registeredTypes(): array
    {
        return array_keys($this->handlers);
    }
}
