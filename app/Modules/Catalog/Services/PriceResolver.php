<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\LandedCostCalculatorContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\Contracts\PromotionApplier;
use App\Modules\Catalog\DTOs\ResolvedPriceDTO;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class PriceResolver implements PriceResolverContract
{
    public function __construct(
        private readonly LandedCostCalculatorContract $landedCostCalculator,
        private readonly PromotionApplier $promotionApplier,
    ) {}

    public function resolveById(
        int $productId,
        ?object $customer = null,
        int $qtyCases = 1,
        string $channel = PriceList::CHANNEL_STANDARD,
        CarbonInterface|string|null $date = null,
    ): ResolvedPriceDTO {
        /** @var Product $product */
        $product = Product::query()->findOrFail($productId);

        return $this->resolve($product, $customer, $qtyCases, $channel, $date);
    }

    public function resolve(
        Product $product,
        ?object $customer = null,
        int $qtyCases = 1,
        string $channel = PriceList::CHANNEL_STANDARD,
        CarbonInterface|string|null $date = null,
    ): ResolvedPriceDTO {
        if ($qtyCases < 1) {
            throw new InvalidArgumentException('Quantity in cases must be at least 1.');
        }

        $asOf = $this->normalizeDate($date);
        $asOfString = $asOf->toDateString();

        [$priceList, $item, $tierUsed] = $this->selectPriceItem($product, $customer, $qtyCases, $channel, $asOfString);

        $basePreVat = Rounding::unitPrice($item->price_pre_vat);

        if ($basePreVat->isNegative()) {
            throw new DomainException("Resolved price for product [{$product->code}] cannot be below zero.");
        }

        $promoDiscount = Rounding::money(
            $this->promotionApplier->apply($product, $customer, $qtyCases, $channel, $basePreVat, $asOf),
        );

        if ($promoDiscount->isNegative()) {
            throw new DomainException('Promotion discount cannot be negative.');
        }

        $netPreVat = Rounding::unitPrice($basePreVat->minus($promoDiscount));
        if ($netPreVat->isNegative()) {
            $netPreVat = BigDecimal::of('0.0000');
            $promoDiscount = Rounding::money($basePreVat);
        }

        $landed = $this->landedCostCalculator->forProduct($product, $asOf);
        $vat = Rounding::money($netPreVat->multipliedBy($landed->vatRatePct)->dividedBy(100, 10, RoundingMode::HalfUp));
        $priceInclVat = Rounding::money(Rounding::money($netPreVat)->plus($vat));

        $netPreVatMoney = Rounding::money($netPreVat);
        $marginAmount = Rounding::money($netPreVatMoney->minus($landed->costExVat));
        $marginPct = $netPreVatMoney->isZero()
            ? BigDecimal::of('0.00')
            : Rounding::money($marginAmount->multipliedBy(100)->dividedBy($netPreVatMoney, 6, RoundingMode::HalfUp));

        return new ResolvedPriceDTO(
            productId: $product->id,
            priceListId: $priceList->id,
            priceListName: $priceList->name,
            tierUsed: $tierUsed,
            pricePreVat: $netPreVat,
            vatRatePct: $landed->vatRatePct,
            vat: $vat,
            priceInclVat: $priceInclVat,
            landedCostExVat: $landed->costExVat,
            landedCostInclVat: $landed->shelfPriceInclVat,
            marginAmount: $marginAmount,
            marginPct: $marginPct,
            isBelowCost: $netPreVatMoney->isLessThan($landed->costExVat),
            promotionDiscount: $promoDiscount,
        );
    }

    /**
     * @return array{0: PriceList, 1: PriceListItem, 2: string}
     */
    private function selectPriceItem(
        Product $product,
        ?object $customer,
        int $qtyCases,
        string $channel,
        string $asOf,
    ): array {
        // 1. Van channel always uses the active van price list.
        if ($channel === PriceList::CHANNEL_VAN) {
            $vanList = PriceList::query()
                ->where('channel', PriceList::CHANNEL_VAN)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if ($vanList !== null) {
                $item = $this->findBestItem($vanList->id, $product->id, $qtyCases, $asOf);
                if ($item !== null) {
                    return [$vanList, $item, 'van'];
                }
            }

            throw new DomainException("No active van price found for product [{$product->code}] on {$asOf}.");
        }

        // 2. Customer's fixed tier (manager-assigned) takes highest priority on non-van channels.
        $customerTier = $this->extractCustomerTier($customer);
        if ($customerTier !== null) {
            $tierList = PriceList::query()
                ->where('channel', PriceList::CHANNEL_TIER)
                ->where('tier_code', $customerTier)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if ($tierList !== null) {
                $item = $this->findBestItem($tierList->id, $product->id, $qtyCases, $asOf);
                if ($item !== null) {
                    return [$tierList, $item, "customer_tier:{$customerTier}"];
                }
            }
        }

        // 3. Standard list: highest min_qty_cases <= qtyCases (quantity tier > standard base price).
        $standardList = PriceList::query()
            ->where('channel', PriceList::CHANNEL_STANDARD)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($standardList !== null) {
            $item = $this->findBestItem($standardList->id, $product->id, $qtyCases, $asOf);
            if ($item !== null) {
                $tier = $item->min_qty_cases > 1
                    ? "qty_tier:{$item->min_qty_cases}+"
                    : 'standard';

                return [$standardList, $item, $tier];
            }
        }

        throw new DomainException("No active price found for product [{$product->code}] on {$asOf}.");
    }

    private function findBestItem(int $priceListId, int $productId, int $qtyCases, string $asOf): ?PriceListItem
    {
        /** @var PriceListItem|null $item */
        $item = PriceListItem::query()
            ->where('price_list_id', $priceListId)
            ->where('product_id', $productId)
            ->whereNotNull('approved_by')
            ->where('min_qty_cases', '<=', $qtyCases)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function (Builder $query) use ($asOf): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('min_qty_cases')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        return $item;
    }

    private function extractCustomerTier(?object $customer): ?string
    {
        if ($customer === null) {
            return null;
        }

        if (method_exists($customer, 'getPriceTier')) {
            $tier = $customer->getPriceTier();

            return is_string($tier) && $tier !== '' ? $tier : null;
        }

        foreach (['tier_code', 'price_tier'] as $property) {
            if (isset($customer->{$property}) && is_string($customer->{$property}) && $customer->{$property} !== '') {
                return $customer->{$property};
            }
        }

        return null;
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
