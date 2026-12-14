<?php

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\DTOs\DepositBreakdownDTO;
use App\Modules\Catalog\Models\Product;
use Carbon\CarbonInterface;

interface DepositResolverContract
{
    public function forCase(Product $product, CarbonInterface|string|null $date = null): DepositBreakdownDTO;

    public function forCaseByProductId(int $productId, CarbonInterface|string|null $date = null): DepositBreakdownDTO;
}
