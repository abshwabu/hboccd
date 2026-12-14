<?php

namespace App\Modules\Purchasing\DTOs;

final readonly class ThreeWayMatchResultDTO
{
    /**
     * @param  list<array{
     *     product_id: int,
     *     po_cases: int,
     *     grn_accepted_cases: int,
     *     invoiced_cases: int,
     *     variance_cases: int,
     *     covered_by_claim_or_credit: bool,
     * }>  $lines
     */
    public function __construct(
        public int $supplierInvoiceId,
        public bool $isMatched,
        public bool $hasUnresolvedMismatch,
        public array $lines,
    ) {}
}
