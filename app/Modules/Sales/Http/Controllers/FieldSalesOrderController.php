<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldSalesOrderController extends Controller
{
    public function __construct(
        private readonly DepotSalesServiceContract $sales,
    ) {}

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'queue_ticket_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'walk_in_name' => ['nullable', 'string', 'max:150'],
            'walk_in_id_number' => ['nullable', 'string', 'max:60'],
            'channel' => ['nullable', 'string', 'in:depot,delivery,van_credit'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty_cases' => ['required', 'integer', 'min:0'],
            'lines.*.qty_loose' => ['nullable', 'integer', 'min:0'],
        ]);

        $order = $this->sales->createOrder(
            header: [
                'branch_id' => (int) $validated['branch_id'],
                'queue_ticket_id' => isset($validated['queue_ticket_id']) ? (int) $validated['queue_ticket_id'] : null,
                'customer_id' => isset($validated['customer_id']) ? (int) $validated['customer_id'] : null,
                'walk_in_name' => $validated['walk_in_name'] ?? null,
                'walk_in_id_number' => $validated['walk_in_id_number'] ?? null,
                'channel' => $validated['channel'] ?? 'depot',
                'notes' => $validated['notes'] ?? null,
            ],
            lines: array_values(array_map(static fn (array $l): array => [
                'product_id' => (int) $l['product_id'],
                'qty_cases' => (int) $l['qty_cases'],
                'qty_loose' => (int) ($l['qty_loose'] ?? 0),
            ], $validated['lines'])),
            clerk: $user,
        );

        return response()->json([
            'data' => [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status,
                'goods_pre_vat' => $order->goods_pre_vat,
                'vat_total' => $order->vat_total,
                'goods_incl_vat' => $order->goods_incl_vat,
            ],
        ], 201);
    }
}
