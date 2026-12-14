<?php

namespace App\Modules\Receiving\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Exceptions\BlindCountNotCompletedException;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

class GoodsReceiptController extends Controller
{
    public function __construct(
        private readonly GoodsReceiptServiceContract $grns,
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

        $grns = GoodsReceipt::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        // Always return blind-count-safe payloads (never exposing ordered_qty or delivery_note_qty)
        return response()->json([
            'data' => $grns->map(fn (GoodsReceipt $g): array => $this->grns->blindCountView($g))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = $this->resolveBranchId($request, $user);

        $validated = $request->validate([
            'gate_log_id' => ['required', 'integer', 'exists:gate_logs,id'],
            'po_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'received_at' => ['nullable', 'date'],
            'is_unordered' => ['nullable', 'boolean'],
            'deviation_id' => ['nullable', 'integer', 'exists:deviation_logs,id'],
            'delivery_note_quantities' => ['nullable', 'array'],
            'lines' => ['nullable', 'array'],
            'lines.*.product_id' => ['required_with:lines', 'integer', 'exists:products,id'],
            'lines.*.delivery_note_qty' => ['nullable', 'integer', 'min:0'],
            'client_uuid' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $grn = $this->grns->createDraft([
                'branch_id' => $branchId,
                'gate_log_id' => (int) $validated['gate_log_id'],
                'po_id' => isset($validated['po_id']) ? (int) $validated['po_id'] : null,
                'supplier_id' => isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
                'received_at' => $validated['received_at'] ?? null,
                'is_unordered' => (bool) ($validated['is_unordered'] ?? false),
                'deviation_id' => isset($validated['deviation_id']) ? (int) $validated['deviation_id'] : null,
                'delivery_note_quantities' => $validated['delivery_note_quantities'] ?? [],
                'lines' => $validated['lines'] ?? [],
                'client_uuid' => $validated['client_uuid'] ?? $request->header('Idempotency-Key'),
                'notes' => $validated['notes'] ?? null,
            ], $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Return blind-count payload (never exposes ordered_qty or delivery_note_qty)
        return response()->json(['data' => $this->grns->blindCountView($grn)], 201);
    }

    public function blindCount(Request $request, int $grnId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $grn = GoodsReceipt::withoutGlobalScopes()->findOrFail($grnId);

        if (! $this->access->can($user, 'receiving.goods_receipts.view', $grn->branch_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(['data' => $this->grns->blindCountView($grn)]);
    }

    public function saveBlindCount(Request $request, int $grnId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $grn = GoodsReceipt::withoutGlobalScopes()->findOrFail($grnId);

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.counted_qty' => ['required', 'integer', 'min:0'],
            'lines.*.damaged_qty' => ['nullable', 'integer', 'min:0'],
            'lines.*.production_date' => ['nullable', 'date'],
            'lines.*.expiry_date' => ['nullable', 'date'],
            'lines.*.batch_code' => ['nullable', 'string', 'max:80'],
            'lines.*.location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'lines.*.quality_issue' => ['nullable', 'string', 'in:broken,leaking,dented,low_fill,label,pallet,other'],
            'lines.*.decision' => ['nullable', 'string', 'in:accept,reject,quarantine'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
            'lines.*.client_uuid' => ['nullable', 'uuid'],
            'empties_received' => ['nullable', 'array'],
            'empties_received.*.type' => ['required_with:empties_received', 'string', 'in:empty_cases,bottles,crates,pallets'],
            'empties_received.*.product_id' => ['nullable', 'integer'],
            'empties_received.*.qty' => ['required_with:empties_received', 'integer', 'min:0'],
            'empties_returned' => ['nullable', 'array'],
            'empties_returned.*.type' => ['required_with:empties_returned', 'string', 'in:empty_cases,bottles,crates,pallets'],
            'empties_returned.*.product_id' => ['nullable', 'integer'],
            'empties_returned.*.qty' => ['required_with:empties_returned', 'integer', 'min:0'],
        ]);

        try {
            $updated = $this->grns->recordBlindCount(
                $grn,
                $validated['lines'],
                $validated['empties_received'] ?? [],
                $validated['empties_returned'] ?? [],
                $user,
            );
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $this->grns->blindCountView($updated)]);
    }

    public function uploadLinePhoto(Request $request, int $grnId, int $lineId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $line = GoodsReceiptLine::query()
            ->where('goods_receipt_id', $grnId)
            ->findOrFail($lineId);

        $request->validate([
            'file' => ['required', 'file', 'image', 'max:10240'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        try {
            $attachmentId = $this->grns->attachLinePhoto($line, $file, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json([
            'data' => [
                'attachment_id' => $attachmentId,
                'goods_receipt_line_id' => $line->id,
            ],
        ], 201);
    }

    public function comparison(Request $request, int $grnId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $grn = GoodsReceipt::withoutGlobalScopes()->findOrFail($grnId);

        try {
            $result = $this->grns->compare($grn, $user);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (BlindCountNotCompletedException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => $result]);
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
