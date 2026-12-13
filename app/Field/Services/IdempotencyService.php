<?php

namespace App\Field\Services;

use App\Field\Models\IdempotencyKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class IdempotencyService
{
    /**
     * Execute a command once per client UUID key, replaying the stored response on retries.
     *
     * @param  callable(): array<string, mixed>  $callback
     * @return array{status: 'applied'|'duplicate'|'rejected', data?: array<string, mixed>, reason?: string}
     */
    public function execute(int $userId, string $key, string $commandType, callable $callback): array
    {
        return DB::transaction(function () use ($userId, $key, $commandType, $callback): array {
            /** @var IdempotencyKey|null $existing */
            $existing = IdempotencyKey::query()
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->user_id !== $userId) {
                    return [
                        'status' => 'rejected',
                        'reason' => 'Idempotency key belongs to another user.',
                    ];
                }

                return [
                    'status' => 'duplicate',
                    'data' => $existing->response,
                ];
            }

            $response = $callback();

            IdempotencyKey::query()->create([
                'key' => $key,
                'user_id' => $userId,
                'command_type' => $commandType,
                'response' => $response,
                'created_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            ]);

            return [
                'status' => 'applied',
                'data' => $response,
            ];
        });
    }
}
