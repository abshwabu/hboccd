<?php

namespace App\Modules\Warehouse\Contracts;

use Carbon\CarbonInterface;

interface StockQueryServiceContract
{
    public function formatQty(int $units, int $unitsPerCase): string;

    /**
     * @return list<array{
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     units_per_case: int,
     *     quantity_units: int,
     *     qty_display: string,
     * }>
     */
    public function bySku(int $branchId, ?string $status = null): array;

    /**
     * @return list<array{
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     batch_id: int,
     *     batch_code: string,
     *     expiry_date: string,
     *     is_blocked: bool,
     *     units_per_case: int,
     *     quantity_units: int,
     *     qty_display: string,
     * }>
     */
    public function byBatch(int $branchId, ?int $productId = null): array;

    /**
     * @return list<array{
     *     location_id: int,
     *     location_code: string,
     *     zone_code: string,
     *     product_id: int,
     *     product_code: string,
     *     units_per_case: int,
     *     quantity_units: int,
     *     qty_display: string,
     * }>
     */
    public function byLocation(int $branchId, ?int $zoneId = null): array;

    /**
     * @return list<array{
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     status: string,
     *     units_per_case: int,
     *     quantity_units: int,
     *     qty_display: string,
     * }>
     */
    public function byStatus(int $branchId): array;

    /**
     * @return list<array{
     *     branch_id: int,
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     units_per_case: int,
     *     available_units: int,
     *     available_display: string,
     *     min_level_units: int,
     *     min_display: string,
     *     max_level_units: int,
     *     max_display: string,
     *     flag: string,
     * }>
     */
    public function minMaxStatus(?int $branchId = null): array;

    /**
     * Query batches with non-zero stock expiring within $days days (used by Module 07 alerts).
     *
     * @return list<array{
     *     branch_id: int,
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     batch_id: int,
     *     batch_code: string,
     *     expiry_date: string,
     *     days_remaining: int,
     *     is_expired: bool,
     *     quantity_units: int,
     *     qty_display: string,
     * }>
     */
    public function stockNearExpiry(int $days, ?int $branchId = null, ?CarbonInterface $asOf = null): array;

    /**
     * Query SKUs whose available stock is below `product_branch_levels.min_level_units`.
     *
     * @return list<array{
     *     branch_id: int,
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     units_per_case: int,
     *     available_units: int,
     *     available_display: string,
     *     min_level_units: int,
     *     min_display: string,
     *     max_level_units: int,
     *     max_display: string,
     *     flag: string,
     * }>
     */
    public function belowMin(?int $branchId = null): array;

    /**
     * Query SKUs whose available stock exceeds `product_branch_levels.max_level_units`.
     *
     * @return list<array{
     *     branch_id: int,
     *     product_id: int,
     *     product_code: string,
     *     product_name: string,
     *     units_per_case: int,
     *     available_units: int,
     *     available_display: string,
     *     min_level_units: int,
     *     min_display: string,
     *     max_level_units: int,
     *     max_display: string,
     *     flag: string,
     * }>
     */
    public function aboveMax(?int $branchId = null): array;
}
