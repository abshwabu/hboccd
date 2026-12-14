<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockReservation;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\StockLedgerEntry;
use App\Support\Qty;
use Carbon\CarbonInterface;

interface StockServiceContract
{
    public function receive(
        int $productId,
        int $batchId,
        int $locationId,
        int|Qty $qty,
        string $status,
        StockDocumentRef $document,
    ): StockLedgerEntry;

    public function issue(
        int $productId,
        int $batchId,
        int $locationId,
        int|Qty $qty,
        StockDocumentRef $document,
        string $fromStatus = StockStatus::AVAILABLE,
    ): StockLedgerEntry;

    public function reserve(
        int $productId,
        int|Qty $qty,
        int $branchId,
        StockDocumentRef $document,
        ?CarbonInterface $asOf = null,
    ): StockReservation;

    /**
     * @return list<StockLedgerEntry>
     */
    public function release(
        StockReservation $reservation,
        ?string $reason = null,
        ?User $user = null,
    ): array;

    /**
     * @return array{out: StockLedgerEntry, in: StockLedgerEntry}
     */
    public function changeStatus(
        int $productId,
        int $batchId,
        int $locationId,
        string $fromStatus,
        string $toStatus,
        int|Qty $qty,
        StockDocumentRef $document,
    ): array;

    /**
     * @return array{out: StockLedgerEntry, in: StockLedgerEntry}
     */
    public function transfer(
        int $productId,
        int $batchId,
        int $fromLocationId,
        int $toLocationId,
        int|Qty $qty,
        StockDocumentRef $document,
        string $status = StockStatus::AVAILABLE,
    ): array;

    /**
     * Complete an approved inter-branch transfer: decrements `in_transit` at the source branch location
     * and increments `available` at the destination branch location atomically.
     *
     * @return array{out: StockLedgerEntry, in: StockLedgerEntry}
     */
    public function completeInterbranchTransit(
        int $productId,
        int $batchId,
        int $fromLocationId,
        int $toLocationId,
        int|Qty $qty,
        StockDocumentRef $document,
    ): array;

    /**
     * @param  list<int>  $ledgerRowIds
     * @return list<StockLedgerEntry>
     */
    public function reverse(array $ledgerRowIds, string $reason, User $user): array;

    public function balanceUnits(int $branchId, int $productId, ?string $status = StockStatus::AVAILABLE): int;
}
