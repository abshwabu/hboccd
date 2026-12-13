<?php

namespace App\Field\Http\Controllers;

use App\Field\Services\FieldCommandRegistry;
use App\Field\Services\IdempotencyService;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FieldSyncController extends Controller
{
    public function __construct(
        private readonly FieldCommandRegistry $registry,
        private readonly IdempotencyService $idempotencyService,
    ) {}

    public function sync(Request $request): JsonResponse
    {
        /** @var array{commands: list<array{uuid: string, type: string, payload: array<string, mixed>, created_at?: string}>} $validated */
        $validated = $request->validate([
            'commands' => ['required', 'array', 'max:100'],
            'commands.*.uuid' => ['required', 'uuid'],
            'commands.*.type' => ['required', 'string', 'max:120'],
            'commands.*.payload' => ['present', 'array'],
            'commands.*.created_at' => ['sometimes', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $results = [];

        foreach ($validated['commands'] as $command) {
            $uuid = $command['uuid'];
            $type = $command['type'];
            $payload = $command['payload'];

            if (! $this->registry->has($type)) {
                $results[] = [
                    'uuid' => $uuid,
                    'status' => 'rejected',
                    'reason' => "Unsupported command type [{$type}].",
                ];

                continue;
            }

            try {
                $outcome = $this->idempotencyService->execute(
                    userId: $user->id,
                    key: $uuid,
                    commandType: $type,
                    callback: fn (): array => $this->registry->dispatch($type, $user, $payload),
                );

                $results[] = array_merge(['uuid' => $uuid], $outcome);
            } catch (ValidationException|DomainException $exception) {
                $results[] = [
                    'uuid' => $uuid,
                    'status' => 'rejected',
                    'reason' => $exception->getMessage(),
                ];
            }
        }

        return response()->json([
            'results' => $results,
        ]);
    }
}
