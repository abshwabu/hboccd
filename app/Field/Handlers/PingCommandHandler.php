<?php

namespace App\Field\Handlers;

use App\Field\Contracts\FieldCommandHandler;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Built-in connectivity/sync verification command handler for the field PWA shell.
 */
final class PingCommandHandler implements FieldCommandHandler
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handle(User $user, array $payload): array
    {
        return [
            'pong' => true,
            'user_id' => $user->id,
            'received_at' => CarbonImmutable::now('Africa/Addis_Ababa')->toIso8601String(),
            'echo' => $payload['message'] ?? null,
        ];
    }
}
