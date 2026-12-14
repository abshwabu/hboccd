<?php

namespace App\Modules\Receiving\Handlers;

use App\Field\Contracts\FieldCommandHandler;
use App\Models\User;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Models\GoodsReceipt;

class GrnBlindCountCommandHandler implements FieldCommandHandler
{
    public function __construct(
        private readonly GoodsReceiptServiceContract $grns,
    ) {}

    public function handle(User $user, array $payload): array
    {
        $grnId = isset($payload['grn_id']) && is_numeric($payload['grn_id'])
            ? (int) $payload['grn_id']
            : 0;

        /** @var GoodsReceipt $grn */
        $grn = GoodsReceipt::withoutGlobalScopes()->findOrFail($grnId);

        /** @var list<array{line_id?: int, product_id: int, counted_qty: int, damaged_qty?: int, production_date?: string|null, expiry_date?: string|null, batch_code?: string|null, location_id?: int|null, quality_issue?: string|null, decision?: string|null, notes?: string|null, client_uuid?: string|null}> $lines */
        $lines = is_array($payload['lines'] ?? null) ? array_values($payload['lines']) : [];
        /** @var list<array{type: string, product_id?: int|null, qty: int}> $emptiesReceived */
        $emptiesReceived = is_array($payload['empties_received'] ?? null) ? array_values($payload['empties_received']) : [];
        /** @var list<array{type: string, product_id?: int|null, qty: int}> $emptiesReturned */
        $emptiesReturned = is_array($payload['empties_returned'] ?? null) ? array_values($payload['empties_returned']) : [];

        $updated = $this->grns->recordBlindCount($grn, $lines, $emptiesReceived, $emptiesReturned, $user);

        return [
            'grn_id' => $updated->id,
            'grn_no' => $updated->grn_no,
            'status' => $updated->status,
            'lines_counted' => $updated->lines->whereNotNull('counted_qty')->count(),
        ];
    }
}
