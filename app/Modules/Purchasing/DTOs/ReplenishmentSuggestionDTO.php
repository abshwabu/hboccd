<?php

namespace App\Modules\Purchasing\DTOs;

use Brick\Math\BigDecimal;

final readonly class ReplenishmentSuggestionDTO
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public int $branchId,
        public int $productId,
        public string $productCode,
        public string $productName,
        public int $unitsPerCase,
        public int $availableUnits,
        public int $inTransitUnits,
        public int $minLevelUnits,
        public int $maxLevelUnits,
        public BigDecimal $avgDailyIssueUnits,
        public int $promoExtraUnits,
        public bool $isUrgent,
        public int $suggestedCases,
        public array $reasons,
    ) {}

    public function effectiveStockUnits(): int
    {
        return $this->availableUnits + $this->inTransitUnits;
    }
}
