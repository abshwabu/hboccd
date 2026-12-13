<?php

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\DTOs\LandedCostDTO;
use App\Modules\Catalog\Models\Product;
use Carbon\CarbonInterface;

interface LandedCostCalculatorContract
{
    public function forProduct(Product $product, CarbonInterface|string|null $date = null): LandedCostDTO;
}
