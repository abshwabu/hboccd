<?php

namespace App\Modules\Empties\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Models\EmptiesReceipt;
use App\Modules\Empties\Models\EmptiesReceiptLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldEmptiesReceiptController extends Controller
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly EmptiesReceiptServiceContract $receipts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchId = (int) $request->query('branch_id', (string) ($user->default_branch_id ?? 0));

        if ($branchId <= 0 || ! $this->access->can($user, 'empties.empties_returns.view', $branchId)) {
            abort(403, 'You do not have permission to view empties receipts for this branch.');
        }

        $items = EmptiesReceipt::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->with('lines')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $items->map(static fn (EmptiesReceipt $r): array => [
                'id' => $r->id,
                'receipt_no' => $r->receipt_no,
                'reference_type' => $r->reference_type,
                'status' => $r->status,
                'sort_completed' => $r->sort_completed,
                'total_credit_etb' => $r->total_credit_etb,
                'lines' => $r->lines->map(static fn (EmptiesReceiptLine $l): array => [
                    'id' => $l->id,
                    'returnable_item_id' => $l->returnable_item_id,
                    'qty_counted_at_source' => $l->qty_counted_at_source,
                    'qty_recounted_at_warehouse' => $l->qty_recounted_at_warehouse,
                    'qty_good' => $l->qty_good,
                    'qty_damaged' => $l->qty_damaged,
                    'qty_foreign' => $l->qty_foreign,
                    'qty_broken' => $l->qty_broken,
                    'deposit_per_unit' => $l->deposit_per_unit,
                    'line_value' => $l->line_value,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function recountAndSort(Request $request, int $receiptId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var EmptiesReceipt $receipt */
        $receipt = EmptiesReceipt::withoutGlobalScopes()->with('lines')->findOrFail($receiptId);

        $validated = $request->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.qty_recounted_at_warehouse' => ['required', 'integer', 'min:0'],
            'lines.*.qty_good' => ['required', 'integer', 'min:0'],
            'lines.*.qty_damaged' => ['required', 'integer', 'min:0'],
            'lines.*.qty_foreign' => ['required', 'integer', 'min:0'],
            'lines.*.qty_broken' => ['required', 'integer', 'min:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->receipts->recordWarehouseRecountAndSort($receipt, $validated['lines'], $user);

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'receipt_no' => $updated->receipt_no,
                'status' => $updated->status,
                'sort_completed' => $updated->sort_completed,
                'total_credit_etb' => $updated->total_credit_etb,
            ],
        ]);
    }

    public function post(Request $request, int $receiptId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var EmptiesReceipt $receipt */
        $receipt = EmptiesReceipt::withoutGlobalScopes()->with('lines')->findOrFail($receiptId);

        $posted = $this->receipts->post($receipt, $user);

        return response()->json([
            'data' => [
                'id' => $posted->id,
                'receipt_no' => $posted->receipt_no,
                'status' => $posted->status,
                'balance_after' => $posted->balance_after,
            ],
        ]);
    }
}
