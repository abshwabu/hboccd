<?php

namespace App\Modules\Receiving\Services;

use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use Illuminate\Support\Facades\DB;

/**
 * Real implementation of Purchasing\Contracts\GoodsReceivedLookup backed by posted GRNs.
 */
class ReceivingGoodsReceivedLookup implements GoodsReceivedLookup
{
    public function acceptedQuantities(int $poId): array
    {
        $rows = DB::table('goods_receipt_lines')
            ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_lines.goods_receipt_id')
            ->where('goods_receipts.po_id', $poId)
            ->where('goods_receipts.status', GoodsReceipt::STATUS_POSTED)
            ->groupBy('goods_receipt_lines.product_id')
            ->selectRaw('goods_receipt_lines.product_id, SUM(goods_receipt_lines.accepted_qty) as accepted_cases')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->product_id] = (int) $row->accepted_cases;
        }

        return $result;
    }

    public function discrepancies(int $grnId): array
    {
        $lines = GoodsReceiptLine::query()
            ->where('goods_receipt_id', $grnId)
            ->get();

        $discrepancies = [];
        foreach ($lines as $line) {
            $expected = $line->delivery_note_qty;
            $accepted = $line->accepted_qty;
            $diff = max(0, $expected - $accepted);

            if ($diff > 0) {
                $type = $line->shelf_life_flagged
                    ? 'expiry'
                    : ($line->damaged_qty > 0 ? 'damage' : ($line->quality_issue !== null ? 'quality' : 'shortage'));

                $discrepancies[] = [
                    'product_id' => $line->product_id,
                    'expected_cases' => $expected,
                    'accepted_cases' => $accepted,
                    'discrepancy_cases' => $diff,
                    'type' => $type,
                    'batch_codes' => $line->batch_code !== null ? [$line->batch_code] : [],
                ];
            }
        }

        return $discrepancies;
    }
}
