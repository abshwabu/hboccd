<?php

namespace App\Field\Contracts;

use App\Models\User;

interface FieldCommandHandler
{
    /**
     * Execute a single offline-queued field command and return its serializable result payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handle(User $user, array $payload): array;
}
