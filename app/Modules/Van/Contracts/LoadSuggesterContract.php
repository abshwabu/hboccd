<?php

namespace App\Modules\Van\Contracts;

use Carbon\CarbonInterface;

interface LoadSuggesterContract
{
    /**
     * Propose cases per SKU from the average sold per route and weekday (from past settled/signed trips)
     * plus active promotions context.
     *
     * @return list<array{
     *     product_id: int,
     *     product_code: string,
     *     avg_sold_cases: int,
     *     suggested_cases: int,
     *     sample_trips: int,
     * }>
     */
    public function suggestForRoute(
        int $branchId,
        int $routeId,
        CarbonInterface|string|null $tripDate = null,
    ): array;
}
