<?php

namespace App\Field\Http\Middleware;

use App\Field\Services\IdempotencyService;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotentRequest
{
    public function __construct(private readonly IdempotencyService $idempotencyService) {}

    public function handle(Request $request, Closure $next, string $commandType = 'http.request'): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || $key === '') {
            return $next($request);
        }

        if (! Str::isUuid($key)) {
            return new JsonResponse([
                'message' => 'The Idempotency-Key header must be a valid UUID.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $outcome = $this->idempotencyService->execute(
            userId: $user->id,
            key: $key,
            commandType: $commandType,
            callback: function () use ($request, $next): array {
                $response = $next($request);

                $decoded = json_decode((string) $response->getContent(), true);

                return [
                    'http_status' => $response->getStatusCode(),
                    'body' => is_array($decoded) ? $decoded : ['raw' => (string) $response->getContent()],
                ];
            },
        );

        if ($outcome['status'] === 'rejected') {
            return new JsonResponse([
                'message' => $outcome['reason'] ?? 'Idempotency key rejected.',
            ], Response::HTTP_CONFLICT);
        }

        $stored = $outcome['data'] ?? [];
        $status = is_int($stored['http_status'] ?? null) ? $stored['http_status'] : Response::HTTP_OK;
        $body = is_array($stored['body'] ?? null) ? $stored['body'] : [];

        $jsonResponse = new JsonResponse($body, $status);

        if ($outcome['status'] === 'duplicate') {
            $jsonResponse->headers->set('X-Idempotent-Replay', 'true');
        }

        return $jsonResponse;
    }
}
