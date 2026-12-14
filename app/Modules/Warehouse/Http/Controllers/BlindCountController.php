<?php

namespace App\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Models\CountSession;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class BlindCountController extends Controller
{
    public function __construct(
        private readonly BlindCountServiceContract $counts,
    ) {}

    public function blindSheet(Request $request, int $sessionId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var CountSession $session */
        $session = CountSession::withoutGlobalScopes()->findOrFail($sessionId);

        try {
            $payload = $this->counts->blindSheetPayload($session, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['data' => $payload]);
    }

    public function submitCount1(Request $request, int $sessionId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var CountSession $session */
        $session = CountSession::withoutGlobalScopes()->findOrFail($sessionId);

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.count1_cases' => ['required', 'integer', 'min:0'],
            'lines.*.count1_loose' => ['nullable', 'integer', 'min:0'],
            'lines.*.client_uuid' => ['nullable', 'uuid'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->counts->submitCount1($session, $validated['lines'], $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->counts->blindSheetPayload($updated, $user)]);
    }

    public function submitRecount(Request $request, int $sessionId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var CountSession $session */
        $session = CountSession::withoutGlobalScopes()->findOrFail($sessionId);

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.recount_cases' => ['required', 'integer', 'min:0'],
            'lines.*.recount_loose' => ['nullable', 'integer', 'min:0'],
            'lines.*.reason_code' => ['nullable', 'string', 'max:4'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = $this->counts->submitRecount($session, $validated['lines'], $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->counts->blindSheetPayload($updated, $user)]);
    }
}
