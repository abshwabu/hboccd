<?php

namespace App\Modules\Purchasing\Contracts;

/**
 * Contract owned by Purchasing and implemented by Module 06 (Receiving).
 * Shipped with NullGoodsReceivedLookup as the documented default until Module 06 binds the real lookup.
 */
interface GoodsReceivedLookup
{
    /**
     * Return accepted received quantities in cases keyed by product_id for a Purchase Order.
     *
     * @return array<int, int>
     */
    public function acceptedQuantities(int $poId): array;

    /**
     * Return receiving discrepancies for a GRN.
     *
     * @return list<array{
     *     product_id: int,
     *     expected_cases: int,
     *     accepted_cases: int,
     *     discrepancy_cases: int,
     *     type: string,
     *     batch_codes?: list<string>,
     *     estimated_amount?: string,
     * }>
     */
    public function discrepancies(int $grnId): array;
}
