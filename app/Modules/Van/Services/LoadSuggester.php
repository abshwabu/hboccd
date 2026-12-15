<?php

namespace App\Modules\Van\Services;

use App\Modules\Van\Contracts\LoadSuggesterContract;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripLoadLine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LoadSuggester implements LoadSuggesterContract
{
    public function suggestForRoute(
        int $branchId,
        int $routeId,
        CarbonInterface|string|null $tripDate = null,
    ): array {
        $date = $tripDate instanceof CarbonInterface
            ? CarbonImmutable::instance($tripDate)->setTimezone('Africa/Addis_Ababa')
            : ($tripDate !== null ? CarbonImmutable::parse($tripDate, 'Africa/Addis_Ababa') : CarbonImmutable::now('Africa/Addis_Ababa'));

        $targetWeekday = $date->dayOfWeek;

        $pastTrips = Trip::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('route_id', $routeId)
            ->whereIn('status', [Trip::STATUS_SETTLED, Trip::STATUS_SIGNED])
            ->with('loadLines')
            ->get()
            ->filter(static fn (Trip $t): bool => $t->trip_date->dayOfWeek === $targetWeekday);

        if ($pastTrips->isEmpty()) {
            return [];
        }

        $unitsPerCase = DB::table('products')
            ->pluck('units_per_case', 'id')
            ->map(static fn (mixed $v): int => max(1, (int) $v))
            ->all();

        $productCodes = DB::table('products')
            ->pluck('code', 'id')
            ->map(static fn (mixed $v): string => (string) $v)
            ->all();

        /** @var array<int, array{total_cases: int, count: int}> $byProduct */
        $byProduct = [];
        foreach ($pastTrips as $trip) {
            foreach ($trip->loadLines as $line) {
                /** @var TripLoadLine $line */
                $soldUnits = max(0, $line->derivedSoldUnits());
                $upc = $unitsPerCase[$line->product_id] ?? 24;
                $soldCases = intdiv($soldUnits + $upc - 1, $upc); // round up partial cases

                if (! isset($byProduct[$line->product_id])) {
                    $byProduct[$line->product_id] = ['total_cases' => 0, 'count' => 0];
                }
                $byProduct[$line->product_id]['total_cases'] += $soldCases;
                $byProduct[$line->product_id]['count']++;
            }
        }

        $suggestions = [];
        foreach ($byProduct as $productId => $stats) {
            $avgCases = (int) round($stats['total_cases'] / max(1, $stats['count']));
            $suggestions[] = [
                'product_id' => $productId,
                'product_code' => $productCodes[$productId] ?? "SKU-{$productId}",
                'avg_sold_cases' => $avgCases,
                'suggested_cases' => max(1, $avgCases),
                'sample_trips' => $stats['count'],
            ];
        }

        usort($suggestions, static fn (array $a, array $b): int => $b['suggested_cases'] <=> $a['suggested_cases']);

        return $suggestions;
    }
}
