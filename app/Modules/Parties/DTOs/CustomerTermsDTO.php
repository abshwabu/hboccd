<?php

namespace App\Modules\Parties\DTOs;

use Brick\Math\BigDecimal;

final readonly class CustomerTermsDTO
{
    public function __construct(
        public int $customerId,
        public string $asOfDate,
        public BigDecimal $creditLimit,
        public int $termsDays,
        public ?int $priceTierId,
        public ?string $tierCode,
    ) {}
}
