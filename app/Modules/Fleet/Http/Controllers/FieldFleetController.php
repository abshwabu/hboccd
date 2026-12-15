<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Fleet\Contracts\FuelAndOdometerServiceContract;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldFleetController extends Controller
{
    public function __construct(
        private readonly VehicleInspectionGate $inspectionGate,
        private readonly FuelAndOdometerServiceContract $fuelService,
    ) {}

    /**
     * Driver pre-trip inspection submission with optional inspection photo paths.
     */
    public function submitPreTripInspection(Request $request): JsonResponse
    {
        /** @var array{branch_id:int, dispatch_sheet_id:int, answers:array<string,bool>, photo_paths?:list<string>} $validated */
        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'dispatch_sheet_id' => ['required', 'integer'],
            'answers' => ['required', 'array', 'min:1'],
            'answers.*' => ['required', 'boolean'],
            'photo_paths' => ['sometimes', 'array'],
            'photo_paths.*' => ['string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $answers = [];
        foreach ($validated['answers'] as $key => $value) {
            $answers[(string) $key] = (bool) $value;
        }

        $status = $this->inspectionGate->inspect(
            branchId: (int) $validated['branch_id'],
            dispatchSheetId: (int) $validated['dispatch_sheet_id'],
            answers: $answers,
            inspector: $user,
        );

        return response()->json([
            'data' => [
                'dispatch_sheet_id' => (int) $validated['dispatch_sheet_id'],
                'passed' => $status->isComplete,
                'photo_count' => count($validated['photo_paths'] ?? []),
            ],
        ], 201);
    }

    /**
     * Driver fuel receipt capture from Field PWA.
     */
    public function recordFuelLog(Request $request): JsonResponse
    {
        /** @var array{vehicle_id:int, date:string, litres:string, unit_price:string, odometer_km:int, station:string, receipt_photo?:string|null, trip_id?:int|null} $validated */
        $validated = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'litres' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'gt:0'],
            'odometer_km' => ['required', 'integer', 'min:0'],
            'station' => ['required', 'string', 'max:150'],
            'receipt_photo' => ['nullable', 'string', 'max:500'],
            'trip_id' => ['nullable', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();

        /** @var Vehicle $vehicle */
        $vehicle = Vehicle::withoutGlobalScopes()->findOrFail((int) $validated['vehicle_id']);

        $log = $this->fuelService->recordFuelLog($vehicle, [
            'date' => $validated['date'],
            'litres' => (string) $validated['litres'],
            'unit_price' => (string) $validated['unit_price'],
            'odometer_km' => (int) $validated['odometer_km'],
            'station' => $validated['station'],
            'receipt_photo' => $validated['receipt_photo'] ?? null,
            'trip_id' => isset($validated['trip_id']) ? (int) $validated['trip_id'] : null,
        ], $user);

        return response()->json([
            'data' => [
                'id' => $log->id,
                'vehicle_id' => $log->vehicle_id,
                'total' => $log->total,
                'odometer_km' => $log->odometer_km,
                'receipt_photo' => $log->receipt_photo,
                'odometer_flag' => $log->odometer_flag,
                'abnormal_economy_flag' => $log->abnormal_economy_flag,
            ],
        ], 201);
    }
}
