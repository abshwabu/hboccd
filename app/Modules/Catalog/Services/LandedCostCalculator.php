<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\DTOs\LandedCostDTO;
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

class LandedCostCalculator implements LandedCostCalculatorContract
{
    public function __construct(private readonly SettingsContract $settings) {}

    public function forProduct(Product $product, CarbonInterface|string|null $date = null): LandedCostDTO
    {
        $asOf = $this->normalizeDate($date);
        $asOfString = $asOf->toDateString();

        $component = $this->resolvePriceComponent($product, $asOfString);
        $exciseRatePct = $this->resolveExciseRate($product, $asOfString);
        $vatRatePct = $this->resolveVatRate($asOf);

        $bottlerPrice = Rounding::unitPrice($component->bottler_unit_price);
        $excise = Rounding::money($bottlerPrice->multipliedBy($exciseRatePct)->dividedBy(100, 10, RoundingMode::HalfUp));
        $serviceCharge = Rounding::money($component->service_charge_per_case);
        $costExVat = Rounding::money(Rounding::money($bottlerPrice)->plus($excise)->plus($serviceCharge));
        $vat = Rounding::money($costExVat->multipliedBy($vatRatePct)->dividedBy(100, 10, RoundingMode::HalfUp));
        $shelfPriceInclVat = Rounding::money($costExVat->plus($vat));

        return new LandedCostDTO(
            productId: $product->id,
            date: $asOfString,
            bottlerPrice: $bottlerPrice,
            exciseRatePct: $exciseRatePct,
            excise: $excise,
            serviceCharge: $serviceCharge,
            costExVat: $costExVat,
            vatRatePct: $vatRatePct,
            vat: $vat,
            shelfPriceInclVat: $shelfPriceInclVat,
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

    private function resolveVatRate(CarbonImmutable $asOf): BigDecimal
    {
        try {
            $value = $this->settings->get('vat_rate', null, $asOf);
            if (is_int($value) || is_string($value)) {
                return BigDecimal::of($value);
            }
        } catch (InvalidArgumentException) {
            // Fall back to standard Ethiopian VAT rate when settings are unseeded.
        }

        return BigDecimal::of('15');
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
