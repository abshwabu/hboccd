<?php

namespace App\Modules\Empties\DTOs;

final readonly class EmptiesPartyBalanceDTO
{
    /**
     * @param  list<array{
     *     returnable_item_id: int,
     *     code: string,
     *     name: string,
     *     type: string,
     *     qty: int,
     *     current_deposit_etb: string,
     *     value_etb: string,
     * }>  $components
     * @param  list<array{
     *     empty_case_product_id: int,
     *     empty_case_code: string,
     *     complete_cases: int,
     *     loose_components: array<string, int>,
     * }>  $cases
     */
    public function __construct(
        public int $branchId,
        public string $partyType,
        public int $partyId,
        public array $components,
        public array $cases,
        public string $totalValueEtb,
    ) {}
}
