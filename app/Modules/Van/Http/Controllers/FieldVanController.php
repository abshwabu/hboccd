<?php

namespace App\Modules\Van\Http\Controllers;

use App\Field\Services\IdempotencyService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Van\Contracts\VanSettlementServiceContract;
use App\Modules\Van\Contracts\VanTripServiceContract;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripEmptiesLine;
use App\Modules\Van\Models\TripLoadLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class FieldVanController extends Controller
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly VanTripServiceContract $trips,
        private readonly VanSettlementServiceContract $settlements,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = (int) $request->query('branch_id', (string) ($user->default_branch_id ?? 0));

        if ($branchId <= 0 || ! $this->access->can($user, 'van.loads.view', $branchId)) {
            abort(403, 'You do not have permission to view van trips for this branch.');
        }

        $query = Trip::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->with(['loadLines', 'emptiesLines', 'breakages', 'expenses', 'creditDeclarations', 'settlement'])
            ->orderByDesc('id');

        if ($request->boolean('mine_only')) {
            $query->where('salesman_id', $user->id);
        }

        $trips = $query->limit(30)->get();

        return response()->json([
            'data' => $trips->map(fn (Trip $t): array => $this->serializeTrip($t))->values()->all(),
        ]);
    }

    public function confirmOpening(Request $request, int $tripId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->with(['loadLines', 'emptiesLines'])->findOrFail($tripId);

        if (in_array($trip->status, [Trip::STATUS_REQUESTED, Trip::STATUS_SIGNED], true)) {
            return response()->json([
                'message' => "Out-of-order command: cannot record return count while trip {$trip->trip_no} is in status [{$trip->status}].",
            ], 422);
        }

        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'confirmed_units' => ['nullable', 'array'],
            'confirmed_units.*.product_id' => ['required', 'integer'],
            'confirmed_units.*.qty_units' => ['required', 'integer', 'min:0'],
        ]);

        $key = (string) ($validated['client_uuid'] ?? Str::uuid()->toString());

        $outcome = $this->idempotency->execute(
            userId: $user->id,
            key: $key,
            commandType: 'van.confirm_opening',
            callback: function () use ($trip, $validated): array {
                $conflicts = [];
                $serverByProduct = $trip->loadLines->keyBy('product_id');

                foreach ($validated['confirmed_units'] ?? [] as $row) {
                    $pid = (int) $row['product_id'];
                    $clientQty = (int) $row['qty_units'];
                    $serverQty = $serverByProduct->has($pid) ? (int) $serverByProduct->get($pid)->opening_units : 0;

                    if ($clientQty !== $serverQty) {
                        $conflicts[] = [
                            'field' => "opening_units.product_{$pid}",
                            'client_value' => $clientQty,
                            'server_value' => $serverQty,
                            'resolution' => 'server_wins',
                        ];
                    }
                }

                if ($trip->status === Trip::STATUS_LOADED || $trip->status === Trip::STATUS_RELEASED) {
                    $trip->forceFill(['status' => Trip::STATUS_ON_ROUTE])->save();
                }

                return [
                    'trip_id' => $trip->id,
                    'trip_no' => $trip->trip_no,
                    'status' => $trip->refresh()->status,
                    'conflicts' => $conflicts,
                ];
            },
        );

        return response()->json(['data' => $outcome]);
    }

    public function recordBreakage(Request $request, int $tripId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->findOrFail($tripId);

        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'product_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
            'photo' => ['required', 'string', 'max:500'],
        ]);

        $key = (string) ($validated['client_uuid'] ?? Str::uuid()->toString());

        $outcome = $this->idempotency->execute(
            userId: $user->id,
            key: $key,
            commandType: 'van.record_breakage',
            callback: function () use ($trip, $validated, $user): array {
                $breakage = $this->trips->recordBreakage(
                    $trip,
                    (int) $validated['product_id'],
                    (int) $validated['qty'],
                    (string) $validated['reason'],
                    (string) $validated['photo'],
                    $user,
                );

                return [
                    'breakage_id' => $breakage->id,
                    'trip_id' => $trip->id,
                    'product_id' => $breakage->product_id,
                    'qty' => $breakage->qty,
                ];
            },
        );

        return response()->json(['data' => $outcome]);
    }

    public function recordExpense(Request $request, int $tripId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->findOrFail($tripId);

        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'category' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'receipt_photo' => ['required', 'string', 'max:500'],
        ]);

        $key = (string) ($validated['client_uuid'] ?? Str::uuid()->toString());

        $outcome = $this->idempotency->execute(
            userId: $user->id,
            key: $key,
            commandType: 'van.record_expense',
            callback: function () use ($trip, $validated, $user): array {
                $expense = $this->trips->recordExpense(
                    $trip,
                    (string) $validated['category'],
                    (string) $validated['amount'],
                    (string) $validated['receipt_photo'],
                    $user,
                );

                return [
                    'expense_id' => $expense->id,
                    'trip_id' => $trip->id,
                    'amount' => $expense->amount,
                    'within_cap' => $expense->within_cap,
                ];
            },
        );

        return response()->json(['data' => $outcome]);
    }

    public function recordReturnCount(Request $request, int $tripId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->with(['loadLines', 'emptiesLines'])->findOrFail($tripId);

        if (in_array($trip->status, [Trip::STATUS_REQUESTED, Trip::STATUS_SIGNED], true)) {
            return response()->json([
                'message' => "Out-of-order command: cannot record return count while trip {$trip->trip_no} is in status [{$trip->status}].",
            ], 422);
        }

        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'full_goods' => ['required', 'array'],
            'full_goods.*.product_id' => ['required', 'integer'],
            'full_goods.*.counted_units' => ['required', 'integer', 'min:0'],
            'empties' => ['present', 'array'],
            'empties.*.returnable_item_id' => ['required', 'integer'],
            'empties.*.condition' => ['required', 'string', 'in:good,damaged,foreign,broken'],
            'empties.*.counted_qty' => ['required', 'integer', 'min:0'],
            'client_expected_totals' => ['nullable', 'array'],
            'client_expected_totals.expected_cash' => ['nullable', 'string'],
            'client_expected_totals.sales_value' => ['nullable', 'string'],
        ]);

        $key = (string) ($validated['client_uuid'] ?? Str::uuid()->toString());

        $outcome = $this->idempotency->execute(
            userId: $user->id,
            key: $key,
            commandType: 'van.return_count',
            callback: function () use ($trip, $validated, $user): array {
                $updated = $this->settlements->recordReturnCounts(
                    $trip,
                    $validated['full_goods'],
                    $validated['empties'],
                    $user,
                );

                $serverExpected = $this->settlements->calculateExpected($updated);
                $conflicts = [];

                foreach (['expected_cash', 'sales_value'] as $metric) {
                    $clientVal = $validated['client_expected_totals'][$metric] ?? null;
                    if ($clientVal !== null && (string) $clientVal !== (string) $serverExpected[$metric]) {
                        $conflicts[] = [
                            'field' => $metric,
                            'client_value' => (string) $clientVal,
                            'server_value' => (string) $serverExpected[$metric],
                            'resolution' => 'server_wins',
                        ];
                    }
                }

                return [
                    'trip_id' => $updated->id,
                    'status' => $updated->status,
                    'server_expected' => $serverExpected,
                    'conflicts' => $conflicts,
                ];
            },
        );

        return response()->json(['data' => $outcome]);
    }

    public function sign(Request $request, int $tripId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Trip $trip */
        $trip = Trip::withoutGlobalScopes()->with(['settlement'])->findOrFail($tripId);

        if (! in_array($trip->status, [Trip::STATUS_COUNTED, Trip::STATUS_SETTLED, Trip::STATUS_SIGNED], true)) {
            return response()->json([
                'message' => "Out-of-order command: cannot sign trip {$trip->trip_no} before return count is completed (current status: [{$trip->status}]).",
            ], 422);
        }

        $validated = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $key = (string) ($validated['client_uuid'] ?? Str::uuid()->toString());

        $outcome = $this->idempotency->execute(
            userId: $user->id,
            key: $key,
            commandType: 'van.sign',
            callback: function () use ($trip, $user): array {
                $expected = $this->settlements->calculateExpected($trip);

                return [
                    'trip_id' => $trip->id,
                    'trip_no' => $trip->trip_no,
                    'signed_by_user_id' => $user->id,
                    'status' => $trip->status,
                    'server_expected_cash' => $expected['expected_cash'],
                ];
            },
        );

        return response()->json(['data' => $outcome]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTrip(Trip $trip): array
    {
        return [
            'id' => $trip->id,
            'trip_no' => $trip->trip_no,
            'branch_id' => $trip->branch_id,
            'trip_type' => $trip->trip_type,
            'vehicle' => $trip->vehicle,
            'salesman_id' => $trip->salesman_id,
            'route_id' => $trip->route_id,
            'trip_date' => $trip->trip_date->toDateString(),
            'status' => $trip->status,
            'load_lines' => $trip->loadLines->map(static fn (TripLoadLine $l): array => [
                'id' => $l->id,
                'product_id' => $l->product_id,
                'opening_units' => $l->opening_units,
                'topup_units' => $l->topup_units,
                'midday_return_units' => $l->midday_return_units,
                'breakage_units' => $l->breakage_units,
                'counted_on_return_units' => $l->counted_on_return_units,
                'derived_sold_units' => $l->derivedSoldUnits(),
            ])->values()->all(),
            'empties_lines' => $trip->emptiesLines->map(static fn (TripEmptiesLine $e): array => [
                'id' => $e->id,
                'returnable_item_id' => $e->returnable_item_id,
                'opening_qty' => $e->opening_qty,
                'condition' => $e->condition,
                'counted_qty' => $e->counted_qty,
            ])->values()->all(),
            'breakages_count' => $trip->breakages->count(),
            'expenses_count' => $trip->expenses->count(),
            'credit_declarations_count' => $trip->creditDeclarations->count(),
            'settlement' => $trip->settlement ? [
                'id' => $trip->settlement->id,
                'settlement_no' => $trip->settlement->settlement_no,
                'status' => $trip->settlement->status,
                'counted_cash' => $trip->settlement->counted_cash,
                'counted_bank' => $trip->settlement->counted_bank,
                'variances' => $trip->settlement->variances,
            ] : null,
        ];
    }
}
