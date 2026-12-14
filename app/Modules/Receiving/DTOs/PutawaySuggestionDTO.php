<?php

namespace App\Modules\Receiving\DTOs;

final readonly class PutawaySuggestionDTO
{
    /**
     * @param  array<string, mixed>  $palletLabelData
     */
    public function __construct(
        public int $goodsReceiptLineId,
        public int $productId,
        public string $productCode,
        public int $batchId,
        public string $batchCode,
        public int $qtyCases,
        public int $qtyUnits,
        public int $fromLocationId,
        public int $suggestedLocationId,
        public string $suggestedLocationCode,
        public string $reason,
        public array $palletLabelData,
    ) {}
}
