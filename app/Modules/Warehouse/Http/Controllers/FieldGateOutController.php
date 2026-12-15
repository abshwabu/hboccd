<?php

namespace App\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Sales\Contracts\DispatchGateway;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldGateOutController extends Controller
{
    public function __construct(
        private readonly DispatchGateway $dispatchGateway,
        private readonly VehicleInspectionGate $inspectionGate,
    ) {}

    public function show(string $passOrQr): JsonResponse
    {
        $pass = $this->dispatchGateway->findGatePass($passOrQr);

        return response()->json([
            'data' => [
                'id' => $pass->id,
                'pass_no' => $pass->passNo,
                'qr_token' => $pass->qrToken,
                'dispatch_sheet_id' => $pass->dispatchSheetId,
                'vehicle_plate' => $pass->vehiclePlate,
                'driver' => $pass->driver,
                'load_summary' => $pass->loadSummary,
                'status' => $pass->status,
                'odometer_out' => $pass->odometerOut,
                'odometer_in' => $pass->odometerIn,
                'released_at' => $pass->releasedAt,
            ],
        ]);
    }

    public function inspect(Request $request, string $passOrQr): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pass = $this->dispatchGateway->findGatePass($passOrQr);

        if ($pass->dispatchSheetId === null) {
            abort(422, 'Gate pass has no linked dispatch sheet.');
        }

        $validated = $request->validate([
            'answers' => ['required', 'array'],
            'answers.tyres' => ['required', 'boolean'],
            'answers.lights' => ['required', 'boolean'],
            'answers.brakes' => ['required', 'boolean'],
            'answers.tarp' => ['required', 'boolean'],
            'answers.fuel' => ['required', 'boolean'],
            'answers.cleanliness' => ['required', 'boolean'],
        ]);

        $status = $this->inspectionGate->inspect(
            branchId: $pass->branchId,
            dispatchSheetId: $pass->dispatchSheetId,
            answers: $validated['answers'],
            inspector: $user,
        );

        return response()->json([
            'data' => [
                'run_id' => $status->runId,
                'is_complete' => $status->isComplete,
                'missing_keys' => $status->missingMandatoryKeys,
            ],
        ]);
    }

    public function gateOut(Request $request, string $passOrQr): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'vehicle_plate' => ['required', 'string', 'max:40'],
            'driver' => ['required', 'string', 'max:160'],
            'load_matched' => ['required', 'boolean'],
            'odometer_out' => ['required', 'integer', 'min:0'],
            'mismatch_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $released = $this->dispatchGateway->gateOut($passOrQr, [
            'vehicle_plate' => (string) $validated['vehicle_plate'],
            'driver' => (string) $validated['driver'],
            'load_matched' => (bool) $validated['load_matched'],
            'odometer_out' => (int) $validated['odometer_out'],
            'mismatch_notes' => isset($validated['mismatch_notes']) ? (string) $validated['mismatch_notes'] : null,
        ], $user);

        return response()->json([
            'data' => [
                'id' => $released->id,
                'pass_no' => $released->passNo,
                'status' => $released->status,
                'odometer_out' => $released->odometerOut,
                'released_at' => $released->releasedAt,
            ],
        ]);
    }
}
