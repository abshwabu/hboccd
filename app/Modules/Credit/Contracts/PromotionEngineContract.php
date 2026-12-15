<?php

namespace App\Modules\Credit\Contracts;

use Carbon\CarbonInterface;

interface PromotionEngineContract
{
    /**
     * Evaluate active promotions for order lines and return the single best non-stacking promotion
     * per line (best for the customer), plus any zero-price free-case lines that still move stock & deposits.
     *
     * @param  list<array{product_id: int, qty_cases: int, price_pre_vat: string}>  $lines
     * @return array{
     *     line_results: list<array{
     *         product_id: int,
     *         qty_cases: int,
     *         promotion_id: ?int,
     *         promotion_name: ?string,
     *         rule_type: ?string,
     *         discount_per_case_pre_vat: string,
     *         total_discount_pre_vat: string,
     *         free_cases: int,
     *     }>,
     *     free_goods_lines: list<array{
     *         product_id: int,
     *         qty_cases: int,
     *         price_pre_vat: string,
     *         promotion_id: int,
     *         promotion_name: string,
     *         moves_stock: bool,
     *         charges_deposit: bool,
     *     }>,
     * }
     */
    public function evaluateLines(
        int $branchId,
        ?int $customerId,
        array $lines,
        ?CarbonInterface $asOf = null,
    ): array;

    /**
     * Read-only list of active promotions for a branch/customer (visible to van salesmen & cashier).
     *
     * @return list<array{id: int, name: string, rule_type: string, params: array<string, mixed>, description: string, ends_at: string}>
     */
    public function activePromotionsFor(
        int $branchId,
        ?int $customerId = null,
        ?CarbonInterface $asOf = null,
    ): array;
}
