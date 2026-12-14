<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\DTOs\DepositBreakdownDTO;
use App\Modules\Catalog\DTOs\DepositItemDTO;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ReturnableDeposit;
use App\Modules\Core\Contracts\SettingsContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class DepositResolver implements DepositResolverContract
{
    public function __construct(private readonly SettingsContract $settings) {}

    public function forCaseByProductId(int $productId, CarbonInterface|string|null $date = null): DepositBreakdownDTO
    {
        /** @var Product $product */
        $product = Product::query()->findOrFail($productId);

        return $this->forCase($product, $date);
    }

    public function forCase(Product $product, CarbonInterface|string|null $date = null): DepositBreakdownDTO
    {
        if (! $product->is_returnable) {
            return new DepositBreakdownDTO(
                items: [],
                netTotal: BigDecimal::of('0.00'),
                vatTotal: BigDecimal::of('0.00'),
                grossTotal: BigDecimal::of('0.00'),
            );
        }

        $asOf = $this->normalizeDate($date);
        $asOfString = $asOf->toDateString();
        $vatRate = $this->resolveVatRate($asOf);

        $links = $product->returnableLinks()->with('returnableItem')->orderBy('id')->get();

        $items = [];
        $netTotal = BigDecimal::of('0.00');
        $vatTotal = BigDecimal::of('0.00');
        $grossTotal = BigDecimal::of('0.00');

        foreach ($links as $link) {
            $returnable = $link->returnableItem;
            if ($returnable === null) {
                continue;
            }

            /** @var ReturnableDeposit|null $deposit */
            $deposit = ReturnableDeposit::query()
                ->where('returnable_item_id', $returnable->id)
                ->whereDate('effective_from', '<=', $asOfString)
                ->where(static function (Builder $query) use ($asOfString): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $asOfString);
                })
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($deposit === null) {
                throw new DomainException("No effective deposit found for returnable item [{$returnable->code}] on {$asOfString}.");
            }

            $unitDeposit = Rounding::money($deposit->deposit_amount);
            $base = Rounding::money($unitDeposit->multipliedBy($link->qty_per_case));

            [$net, $vat, $gross] = match ($deposit->vat_treatment) {
                ReturnableDeposit::VAT_EXCLUSIVE => [
                    $base,
                    $v = Rounding::money($base->multipliedBy($vatRate)->dividedBy(100, 10, RoundingMode::HalfUp)),
                    Rounding::money($base->plus($v)),
                ],
                ReturnableDeposit::VAT_INCLUSIVE => [
                    $n = Rounding::money($base->dividedBy(BigDecimal::of('1')->plus($vatRate->dividedBy(100, 10, RoundingMode::HalfUp)), 10, RoundingMode::HalfUp)),
                    Rounding::money($base->minus($n)),
                    $base,
                ],
                default => [
                    $base,
                    BigDecimal::of('0.00'),
                    $base,
                ],
            };

            $netTotal = $netTotal->plus($net);
            $vatTotal = $vatTotal->plus($vat);
            $grossTotal = $grossTotal->plus($gross);

            $items[] = new DepositItemDTO(
                returnableItemId: $returnable->id,
                code: $returnable->code,
                name: $returnable->name,
                type: $returnable->type,
                qtyPerCase: $link->qty_per_case,
                unitDeposit: $unitDeposit,
                vatTreatment: $deposit->vat_treatment,
                netAmount: $net,
                vatAmount: $vat,
                grossAmount: $gross,
            );
        }

        return new DepositBreakdownDTO(
            items: $items,
            netTotal: Rounding::money($netTotal),
            vatTotal: Rounding::money($vatTotal),
            grossTotal: Rounding::money($grossTotal),
        );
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
