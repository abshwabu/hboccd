<?php

namespace App\Modules\Receiving\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\Models\PutawayTask;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PutawayController extends Controller
{
    public function __construct(
        private readonly PutawaySuggesterContract $putaway,
        private readonly AccessServiceContract $access,
        private readonly BranchContextContract $branchContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = $this->resolveBranchId($request, $user);

        if (! $this->access->can($user, 'receiving.goods_receipts.view', $branchId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $tasks = PutawayTask::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $locations = DB::table('locations')
            ->join('zones', 'zones.id', '=', 'locations.zone_id')
            ->where('locations.branch_id', $branchId)
            ->whereIn('zones.type', ['main', 'sub_main'])
            ->where('locations.status', 'active')
            ->whereNull('locations.archived_at')
            ->orderBy('locations.pick_priority')
            ->get(['locations.id', 'locations.code', 'zones.type as zone_type']);

        return response()->json([
            'data' => $tasks,
            'locations' => $locations,
        ]);
    }

    public function confirm(Request $request, int $taskId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PutawayTask $task */
        $task = PutawayTask::withoutGlobalScopes()->findOrFail($taskId);

        $validated = $request->validate([
            'target_location_id' => ['required', 'integer', 'exists:locations,id'],
            'override_reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $confirmed = $this->putaway->confirmPutaway(
                $task,
                (int) $validated['target_location_id'],
                $validated['override_reason'] ?? null,
                $user,
            );
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $confirmed]);
    }

    private function resolveBranchId(Request $request, User $user): int
    {
        $requested = $request->integer('branch_id');
        if ($requested > 0) {
            return $requested;
        }

        return (int) ($this->branchContext->currentBranchId() ?? $user->branches()->value('branches.id') ?? 0);
    }
}
