<?php

namespace App\Modules\Catalog\Contracts;

use App\Modules\Catalog\DTOs\ResolvedPriceDTO;
use App\Modules\Catalog\Models\Product;
use Carbon\CarbonInterface;

interface PriceResolverContract
{
    public function resolve(
        Product $product,
        ?object $customer = null,
        int $qtyCases = 1,
        string $channel = 'standard',
        CarbonInterface|string|null $date = null,
    ): ResolvedPriceDTO;

    public function resolveById(
        int $productId,
        ?object $customer = null,
        int $qtyCases = 1,
        string $channel = 'standard',
        CarbonInterface|string|null $date = null,
    ): ResolvedPriceDTO;
}
