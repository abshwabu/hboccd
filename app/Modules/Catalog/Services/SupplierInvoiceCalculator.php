<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\SupplierInvoiceCalculatorContract;
use App\Modules\Catalog\DTOs\SupplierInvoiceLineInput;
use App\Modules\Catalog\DTOs\SupplierInvoiceLineResult;
use App\Modules\Catalog\DTOs\SupplierInvoiceResult;
use App\Modules\Catalog\Models\ExciseClass;
use App\Modules\Catalog\Models\ExciseClassRate;
use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Contracts\SettingsContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Exact Ethiopian OCCD bottler invoice calculator:
 * A = sum(qty * unit_price)
 * B = 25% * A (soft drinks)
 * C = 10% * A (carbonated mineral water)
 * D = sum(qty * fixed_service_charge_per_case, no excise)
 * E = A + B + C + D (from rounded parts)
 * F = 15% * E (from rounded E)
 * G = E + F
 * H = 3% * (A + D)
 * payable = G - H
 */
class SupplierInvoiceCalculator implements SupplierInvoiceCalculatorContract
{
    public function __construct(private readonly SettingsContract $settings) {}

    /**
     * @param  list<SupplierInvoiceLineInput>  $lines
     * @param  array{
     *     date?: CarbonInterface|string|null,
     *     vat_rate?: BigDecimal|int|string,
     *     withholding_rate?: BigDecimal|int|string,
     *     bottler_totals?: array<string, BigDecimal|int|string>,
     * }  $options
     */
    public function calculate(array $lines, array $options = []): SupplierInvoiceResult
    {
        $asOf = $this->normalizeDate($options['date'] ?? null);
        $asOfString = $asOf->toDateString();

        $vatRate = isset($options['vat_rate'])
            ? BigDecimal::of($options['vat_rate'])
            : $this->settingDecimal('vat_rate', $asOf, '15');

        $whtRate = isset($options['withholding_rate'])
            ? BigDecimal::of($options['withholding_rate'])
            : $this->settingDecimal('withholding_rate', $asOf, '3');

        $lineResults = [];
        $totalA = BigDecimal::of('0.00');
        $softDrinksA = BigDecimal::of('0.00');
        $carbonatedWaterA = BigDecimal::of('0.00');
        $softDrinkRate = BigDecimal::of('25');
        $carbonatedWaterRate = BigDecimal::of('10');
        $totalD = BigDecimal::of('0.00');
        $totalLineDiff = BigDecimal::of('0.00');

        foreach ($lines as $input) {
            if ($input->qtyCases < 0) {
                throw new InvalidArgumentException('Invoice line quantity cannot be negative.');
            }

            $product = $input->product instanceof Product
                ? $input->product
                : Product::query()->findOrFail($input->product);
            $product->loadMissing('exciseClass');
            $exciseCode = $product->exciseClass->code ?? ExciseClass::CODE_NONE;
            $exciseRate = $this->resolveExciseRate($product, $asOfString);

            $component = null;
            if ($input->unitPrice === null || $input->serviceChargePerCase === null) {
                $component = $this->resolvePriceComponent($product, $asOfString);
            }

            $unitPrice = $input->unitPrice !== null
                ? Rounding::unitPrice($input->unitPrice)
                : Rounding::unitPrice($component->bottler_unit_price ?? '0');

            $serviceChargePerCase = $input->serviceChargePerCase !== null
                ? Rounding::money($input->serviceChargePerCase)
                : Rounding::money($component->service_charge_per_case ?? '0');

            $qty = BigDecimal::of($input->qtyCases);
            $recomputedLineTotal = Rounding::money($qty->multipliedBy($unitPrice));

            if ($input->bottlerLineTotal !== null) {
                $lineTotal = Rounding::money($input->bottlerLineTotal);
                $lineDiff = Rounding::money($lineTotal->minus($recomputedLineTotal));
            } else {
                $lineTotal = $recomputedLineTotal;
                $lineDiff = BigDecimal::of('0.00');
            }

            $lineExcise = Rounding::money($lineTotal->multipliedBy($exciseRate)->dividedBy(100, 10, RoundingMode::HalfUp));
            $lineServiceCharge = Rounding::money($qty->multipliedBy($serviceChargePerCase));

            $totalA = $totalA->plus($lineTotal);
            $totalD = $totalD->plus($lineServiceCharge);
            $totalLineDiff = $totalLineDiff->plus($lineDiff);

            if ($exciseCode === ExciseClass::CODE_SOFT_DRINK) {
                $softDrinksA = $softDrinksA->plus($lineTotal);
                $softDrinkRate = $exciseRate;
            } elseif ($exciseCode === ExciseClass::CODE_CARBONATED_WATER) {
                $carbonatedWaterA = $carbonatedWaterA->plus($lineTotal);
                $carbonatedWaterRate = $exciseRate;
            }

            $lineResults[] = new SupplierInvoiceLineResult(
                productId: $product->id,
                productCode: $product->code,
                exciseClassCode: $exciseCode,
                qtyCases: $input->qtyCases,
                unitPrice: $unitPrice,
                recomputedLineTotal: $recomputedLineTotal,
                lineTotal: $lineTotal,
                lineTotalDifference: $lineDiff,
                exciseRatePct: $exciseRate,
                exciseAmount: $lineExcise,
                serviceChargePerCase: $serviceChargePerCase,
                serviceChargeAmount: $lineServiceCharge,
            );
        }

        $a = Rounding::money($totalA);
        $b = Rounding::money($softDrinksA->multipliedBy($softDrinkRate)->dividedBy(100, 10, RoundingMode::HalfUp));
        $c = Rounding::money($carbonatedWaterA->multipliedBy($carbonatedWaterRate)->dividedBy(100, 10, RoundingMode::HalfUp));
        $d = Rounding::money($totalD);
        $e = Rounding::money($a->plus($b)->plus($c)->plus($d));
        $f = Rounding::money($e->multipliedBy($vatRate)->dividedBy(100, 10, RoundingMode::HalfUp));
        $g = Rounding::money($e->plus($f));
        $h = Rounding::money($a->plus($d)->multipliedBy($whtRate)->dividedBy(100, 10, RoundingMode::HalfUp));
        $payable = Rounding::money($g->minus($h));

        $computedMap = [
            'a' => $a,
            'b' => $b,
            'c' => $c,
            'd' => $d,
            'e' => $e,
            'f' => $f,
            'g' => $g,
            'h' => $h,
            'payable' => $payable,
        ];

        $differences = [
            'lines' => Rounding::money($totalLineDiff),
        ];

        $bottlerTotals = $options['bottler_totals'] ?? [];
        foreach ($bottlerTotals as $key => $typed) {
            $normalizedKey = strtolower($key);
            if (array_key_exists($normalizedKey, $computedMap)) {
                $differences[$normalizedKey] = Rounding::money(
                    $computedMap[$normalizedKey]->minus(Rounding::money($typed)),
                );
            }
        }

        return new SupplierInvoiceResult(
            lines: $lineResults,
            a: $a,
            b: $b,
            c: $c,
            d: $d,
            e: $e,
            f: $f,
            g: $g,
            h: $h,
            payable: $payable,
            differences: $differences,
        );
    }

    private function resolvePriceComponent(Product $product, string $asOf): PriceComponent
    {
        /** @var PriceComponent|null $component */
        $component = PriceComponent::query()
            ->where('product_id', $product->id)
            ->whereNotNull('approved_by')
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function (Builder $query) use ($asOf): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($component === null) {
            throw new DomainException("No effective price component found for product [{$product->code}] on {$asOf}.");
        }

        return $component;
    }

    private function resolveExciseRate(Product $product, string $asOf): BigDecimal
    {
        /** @var ExciseClassRate|null $rate */
        $rate = ExciseClassRate::query()
            ->where('class_id', $product->excise_class_id)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function (Builder $query) use ($asOf): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        return $rate !== null ? BigDecimal::of($rate->rate_pct) : BigDecimal::of('0');
    }

    private function settingDecimal(string $key, CarbonImmutable $asOf, string $fallback): BigDecimal
    {
        try {
            $value = $this->settings->get($key, null, $asOf);
            if (is_int($value) || is_string($value)) {
                return BigDecimal::of($value);
            }
        } catch (InvalidArgumentException) {
            // Fall back to default when settings are unseeded.
        }

        return BigDecimal::of($fallback);
    }

    private function normalizeDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date === null) {
            return CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        }

        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->startOfDay();
        }

        return CarbonImmutable::parse($date, 'Africa/Addis_Ababa')->startOfDay();
    }
}
