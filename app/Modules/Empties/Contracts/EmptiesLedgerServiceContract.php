<?php

namespace App\Modules\Empties\Contracts;

use App\Models\User;
use App\Modules\Empties\DTOs\EmptiesPartyBalanceDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use Carbon\CarbonInterface;

interface EmptiesLedgerServiceContract
{
    /**
     * Append a single loose component movement (bottle, crate, or pallet) to empties_ledger
     * and update empties_stock atomically when party_type is 'warehouse'.
     */
    public function recordComponentMovement(
        int $branchId,
        string $partyType,
        ?int $partyId,
        int $returnableItemId,
        int $qtyDelta,
        string $condition,
        string $documentType,
        int $documentId,
        ?string $documentNo = null,
        ?int $locationId = null,
        ?User $user = null,
        ?CarbonInterface $postedAt = null,
        ?string $notes = null,
    ): EmptiesLedgerEntry;

    /**
     * Expand N empty cases of a returnable product or empty-case SKU into separate bottle and crate
     * ledger rows via returnable_links. PET products (non-returnable with no links) return [] and
     * NEVER create returnable rows.
     *
     * @return list<EmptiesLedgerEntry>
     */
    public function recordEmptyCaseSkuMovement(
        int $branchId,
        string $partyType,
        ?int $partyId,
        int $productId,
        int $casesDelta,
        string $condition,
        string $documentType,
        int $documentId,
        ?string $documentNo = null,
        ?int $locationId = null,
        ?User $user = null,
        ?CarbonInterface $postedAt = null,
        ?string $notes = null,
    ): array;

    /**
     * Return customer or bottler balance in components, equivalent cases (via empty-case link),
     * and ETB at the current effective deposit.
     */
    public function partyBalance(
        int $branchId,
        string $partyType,
        int $partyId,
        ?CarbonInterface $asOf = null,
    ): EmptiesPartyBalanceDTO;

    /**
     * Depot empties stock summary grouped by returnable_item (bottles, crates, pallets separate) and condition.
     *
     * @return list<array{
     *     returnable_item_id: int,
     *     code: string,
     *     name: string,
     *     type: string,
     *     condition: string,
     *     location_id: int|null,
     *     qty: int,
     *     current_deposit_etb: string,
     *     value_etb: string,
     * }>
     */
    public function depotStockSummary(int $branchId, ?CarbonInterface $asOf = null): array;

    /**
     * Lookup effective deposit amount (ETB) for a returnable_item at the given date.
     */
    public function currentDeposit(int $returnableItemId, ?CarbonInterface $asOf = null): string;
}
