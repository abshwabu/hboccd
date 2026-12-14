<?php

namespace App\Modules\Receiving\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Models\GateLog;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class GateLogController extends Controller
{
    public function __construct(
        private readonly GateLogServiceContract $gateLogs,
        private readonly AccessServiceContract $access,
        private readonly BranchContextContract $branchContext,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = $this->resolveBranchId($request, $user);

        if (! $this->access->can($user, 'receiving.gate_logs.view', $branchId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $items = GateLog::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = $this->resolveBranchId($request, $user);

        $validated = $request->validate([
            'truck_plate' => ['required', 'string', 'max:40'],
            'driver_name' => ['required', 'string', 'max:120'],
            'driver_id_number' => ['required', 'string', 'max:60'],
            'load_number' => ['nullable', 'string', 'max:60'],
            'seal_number' => ['nullable', 'string', 'max:60'],
            'po_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'documents_received' => ['nullable', 'array'],
            'documents_received.delivery_note' => ['nullable', 'boolean'],
            'documents_received.bottler_invoice' => ['nullable', 'boolean'],
            'documents_received.waybill' => ['nullable', 'boolean'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $gateLog = $this->gateLogs->recordArrival([
                'branch_id' => $branchId,
                'truck_plate' => $validated['truck_plate'],
                'driver_name' => $validated['driver_name'],
                'driver_id_number' => $validated['driver_id_number'],
                'load_number' => $validated['load_number'] ?? null,
                'seal_number' => $validated['seal_number'] ?? null,
                'po_id' => $validated['po_id'] ?? null,
                'documents_received' => $validated['documents_received'] ?? [],
                'client_uuid' => $validated['client_uuid'] ?? $request->header('Idempotency-Key'),
                'notes' => $validated['notes'] ?? null,
            ], $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['data' => $gateLog], 201);
    }

    public function admit(Request $request, int $gateLogId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $gateLog = GateLog::withoutGlobalScopes()->findOrFail($gateLogId);

        $validated = $request->validate([
            'documents_received' => ['nullable', 'array'],
            'documents_received.delivery_note' => ['nullable', 'boolean'],
            'documents_received.bottler_invoice' => ['nullable', 'boolean'],
            'documents_received.waybill' => ['nullable', 'boolean'],
        ]);

        try {
            $updated = $this->gateLogs->admit($gateLog, $validated['documents_received'] ?? null, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function release(Request $request, int $gateLogId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $gateLog = GateLog::withoutGlobalScopes()->findOrFail($gateLogId);

        try {
            $updated = $this->gateLogs->release($gateLog, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $updated]);
    }

    public function uploadPhoto(Request $request, int $gateLogId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $gateLog = GateLog::withoutGlobalScopes()->findOrFail($gateLogId);

        $validated = $request->validate([
            'photo_type' => ['required', 'in:document,seal'],
            'file' => ['required', 'file', 'image', 'max:10240'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        try {
            $attachmentId = $this->gateLogs->attachPhoto($gateLog, $validated['photo_type'], $file, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json([
            'data' => [
                'attachment_id' => $attachmentId,
                'photo_type' => $validated['photo_type'],
                'gate_log_id' => $gateLog->id,
            ],
        ], 201);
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
