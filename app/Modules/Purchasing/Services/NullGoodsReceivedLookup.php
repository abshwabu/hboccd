<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;

/**
 * Default lookup returning empty quantities/discrepancies until Module 06 (Receiving) binds the real implementation.
 */
class NullGoodsReceivedLookup implements GoodsReceivedLookup
{
    public function acceptedQuantities(int $poId): array
    {
        return [];
    }

    public function discrepancies(int $grnId): array
    {
        return [];
    }
}
