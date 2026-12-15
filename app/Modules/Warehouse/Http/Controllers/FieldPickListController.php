<?php

namespace App\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Models\PickLine;
use App\Modules\Warehouse\Models\PickList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldPickListController extends Controller
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly PickListServiceContract $pickLists,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = (int) $request->query('branch_id', (string) ($user->default_branch_id ?? 0));

        if ($branchId <= 0 || ! $this->access->can($user, 'warehouse.stock.view', $branchId)) {
            abort(403, 'You do not have permission to view pick lists for this branch.');
        }

        $status = $request->query('status');
        $query = PickList::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->with('lines')
            ->orderByDesc('id');

        if (is_string($status) && in_array($status, PickList::STATUSES, true)) {
            $query->where('status', $status);
        }

        $items = $query->limit(50)->get();

        return response()->json([
            'data' => $items->map(function (PickList $p): array {
                $loadLines = $this->pickLists->loadOrderLines($p);

                return [
                    'id' => $p->id,
                    'pick_no' => $p->pick_no,
                    'source_type' => $p->source_type,
                    'source_id' => $p->source_id,
                    'truck_route_ref' => $p->truck_route_ref,
                    'status' => $p->status,
                    'picker_id' => $p->picker_id,
                    'verifier_id' => $p->verifier_id,
                    'lines' => $p->lines->map(static fn (PickLine $l): array => [
                        'id' => $l->id,
                        'product_id' => $l->product_id,
                        'batch_id' => $l->batch_id,
                        'location_id' => $l->location_id,
                        'location_path' => $l->location_path,
                        'qty_units' => $l->qty_units,
                        'picked_units' => $l->picked_units,
                        'short_reason' => $l->short_reason,
                        'drop_sequence' => $l->drop_sequence,
                        'verified_units' => $l->verified_units,
                    ])->values()->all(),
                    'load_order_lines' => array_map(static fn (PickLine $l): array => [
                        'id' => $l->id,
                        'product_id' => $l->product_id,
                        'drop_sequence' => $l->drop_sequence,
                        'location_path' => $l->location_path,
                        'qty_units' => $l->verified_units ?? $l->picked_units ?? $l->qty_units,
                    ], $loadLines),
                ];
            })->values()->all(),
        ]);
    }

    public function submitPick(Request $request, int $pickListId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PickList $pickList */
        $pickList = PickList::withoutGlobalScopes()->with('lines')->findOrFail($pickListId);

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.picked_units' => ['required', 'integer', 'min:0'],
            'lines.*.short_reason' => ['nullable', 'string', 'in:S,D,L,O'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->pickLists->submitPick($pickList, $validated['lines'], $user);

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'pick_no' => $updated->pick_no,
                'status' => $updated->status,
                'picker_id' => $updated->picker_id,
            ],
        ]);
    }

    public function verifyPick(Request $request, int $pickListId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PickList $pickList */
        $pickList = PickList::withoutGlobalScopes()->with('lines')->findOrFail($pickListId);

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.verified_units' => ['required', 'integer', 'min:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $verified = $this->pickLists->verifyPick($pickList, $validated['lines'], $user);

        return response()->json([
            'data' => [
                'id' => $verified->id,
                'pick_no' => $verified->pick_no,
                'status' => $verified->status,
                'verifier_id' => $verified->verifier_id,
            ],
        ]);
    }

    public function markLoaded(Request $request, int $pickListId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var PickList $pickList */
        $pickList = PickList::withoutGlobalScopes()->findOrFail($pickListId);

        $loaded = $this->pickLists->markLoaded($pickList, $user);

        return response()->json([
            'data' => [
                'id' => $loaded->id,
                'pick_no' => $loaded->pick_no,
                'status' => $loaded->status,
            ],
        ]);
    }
}
