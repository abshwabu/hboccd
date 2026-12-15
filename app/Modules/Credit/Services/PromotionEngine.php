<?php

namespace App\Modules\Credit\Services;

use App\Modules\Credit\Contracts\PromotionEngineContract;
use App\Modules\Credit\Models\Promotion;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class PromotionEngine implements PromotionEngineContract
{
    public function evaluateLines(
        int $branchId,
        ?int $customerId,
        array $lines,
        ?CarbonInterface $asOf = null,
    ): array {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $active = Promotion::query()
            ->where('status', Promotion::STATUS_ACTIVE)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $lineResults = [];
        $freeGoodsLines = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $qtyCases = max(0, (int) $line['qty_cases']);
            $pricePreVat = BigDecimal::of($line['price_pre_vat']);

            $bestPromo = null;
            $bestBenefit = BigDecimal::of('0.00');
            $bestDiscountPerCase = BigDecimal::of('0.0000');
            $bestTotalDiscount = BigDecimal::of('0.00');
            $bestFreeCases = 0;

            foreach ($active as $promo) {
                /** @var Promotion $promo */
                if (! $this->matchesScope($promo->product_scope, $productId)) {
                    continue;
                }
                if (! $this->matchesScope($promo->customer_scope, $customerId)) {
                    continue;
                }

                $eval = $this->evaluateSinglePromotion($promo, $qtyCases, $pricePreVat);
                if ($eval['benefit']->isGreaterThan($bestBenefit)) {
                    $bestPromo = $promo;
                    $bestBenefit = $eval['benefit'];
                    $bestDiscountPerCase = $eval['discount_per_case'];
                    $bestTotalDiscount = $eval['total_discount'];
                    $bestFreeCases = $eval['free_cases'];
                }
            }

            $lineResults[] = [
                'product_id' => $productId,
                'qty_cases' => $qtyCases,
                'promotion_id' => $bestPromo?->id,
                'promotion_name' => $bestPromo?->name,
                'rule_type' => $bestPromo?->rule_type,
                'discount_per_case_pre_vat' => (string) Rounding::unitPrice($bestDiscountPerCase),
                'total_discount_pre_vat' => (string) Rounding::money($bestTotalDiscount),
                'free_cases' => $bestFreeCases,
            ];

            if ($bestPromo !== null && $bestFreeCases > 0) {
                $freeGoodsLines[] = [
                    'product_id' => $productId,
                    'qty_cases' => $bestFreeCases,
                    'price_pre_vat' => '0.0000',
                    'promotion_id' => $bestPromo->id,
                    'promotion_name' => $bestPromo->name,
                    'moves_stock' => true,
                    'charges_deposit' => true,
                ];
            }
        }

        return [
            'line_results' => $lineResults,
            'free_goods_lines' => $freeGoodsLines,
        ];
    }

    public function activePromotionsFor(
        int $branchId,
        ?int $customerId = null,
        ?CarbonInterface $asOf = null,
    ): array {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $promos = Promotion::query()
            ->where('status', Promotion::STATUS_ACTIVE)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($promos as $promo) {
            /** @var Promotion $promo */
            if ($customerId !== null && ! $this->matchesScope($promo->customer_scope, $customerId)) {
                continue;
            }
            $result[] = [
                'id' => $promo->id,
                'name' => $promo->name,
                'rule_type' => $promo->rule_type,
                'params' => $promo->params,
                'description' => (string) ($promo->description ?? $promo->name),
                'ends_at' => $promo->ends_at->toIso8601String(),
            ];
        }

        return $result;
    }

    /**
     * @param  list<int>|null  $scope
     */
    private function matchesScope(?array $scope, ?int $id): bool
    {
        if ($scope === null || $scope === []) {
            return true;
        }

        if ($id === null) {
            return false;
        }

        return in_array($id, array_map('intval', $scope), true);
    }

    /**
     * @return array{benefit: BigDecimal, discount_per_case: BigDecimal, total_discount: BigDecimal, free_cases: int}
     */
    private function evaluateSinglePromotion(Promotion $promo, int $qtyCases, BigDecimal $pricePreVat): array
    {
        if ($qtyCases <= 0) {
            return [
                'benefit' => BigDecimal::of('0.00'),
                'discount_per_case' => BigDecimal::of('0.0000'),
                'total_discount' => BigDecimal::of('0.00'),
                'free_cases' => 0,
            ];
        }

        $params = $promo->params;

        if ($promo->rule_type === Promotion::RULE_PERCENT_DISCOUNT) {
            $percent = BigDecimal::of((string) ($params['percent'] ?? '0'));
            if ($percent->compareTo(BigDecimal::zero()) <= 0) {
                return ['benefit' => BigDecimal::of('0.00'), 'discount_per_case' => BigDecimal::of('0.0000'), 'total_discount' => BigDecimal::of('0.00'), 'free_cases' => 0];
            }

            $discPerCase = $pricePreVat->multipliedBy($percent)->dividedBy(100, 4, RoundingMode::HalfUp);
            $totalDisc = Rounding::money($discPerCase->multipliedBy($qtyCases));

            return [
                'benefit' => $totalDisc,
                'discount_per_case' => $discPerCase,
                'total_discount' => $totalDisc,
                'free_cases' => 0,
            ];
        }

        if ($promo->rule_type === Promotion::RULE_FIXED_PRICE) {
            $fixed = BigDecimal::of((string) ($params['fixed_price_pre_vat'] ?? '0'));
            if ($fixed->compareTo(BigDecimal::zero()) <= 0 || ! $pricePreVat->isGreaterThan($fixed)) {
                return ['benefit' => BigDecimal::of('0.00'), 'discount_per_case' => BigDecimal::of('0.0000'), 'total_discount' => BigDecimal::of('0.00'), 'free_cases' => 0];
            }

            $discPerCase = Rounding::unitPrice($pricePreVat->minus($fixed));
            $totalDisc = Rounding::money($discPerCase->multipliedBy($qtyCases));

            return [
                'benefit' => $totalDisc,
                'discount_per_case' => $discPerCase,
                'total_discount' => $totalDisc,
                'free_cases' => 0,
            ];
        }

        if ($promo->rule_type === Promotion::RULE_FREE_CASES) {
            $buy = max(1, (int) ($params['buy_cases'] ?? 1));
            $free = max(0, (int) ($params['free_cases'] ?? 0));
            $freeQty = intdiv($qtyCases, $buy) * $free;

            if ($freeQty <= 0) {
                return ['benefit' => BigDecimal::of('0.00'), 'discount_per_case' => BigDecimal::of('0.0000'), 'total_discount' => BigDecimal::of('0.00'), 'free_cases' => 0];
            }

            $benefit = Rounding::money($pricePreVat->multipliedBy($freeQty));

            return [
                'benefit' => $benefit,
                'discount_per_case' => BigDecimal::of('0.0000'),
                'total_discount' => BigDecimal::of('0.00'),
                'free_cases' => $freeQty,
            ];
        }

        return [
            'benefit' => BigDecimal::of('0.00'),
            'discount_per_case' => BigDecimal::of('0.0000'),
            'total_discount' => BigDecimal::of('0.00'),
            'free_cases' => 0,
        ];
    }
}
