<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockAllocationLine;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockReservation;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Events\StockMoved;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockBalance;
use App\Modules\Warehouse\Models\StockLedgerEntry;
use App\Modules\Warehouse\Models\Zone;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService implements StockServiceContract
{
    public function receive(
        int $productId,
        int $batchId,
        int $locationId,
        int|Qty $qty,
        string $status,
        StockDocumentRef $document,
    ): StockLedgerEntry {
        $units = $this->positiveUnits($qty);
        $this->assertValidStatus($status);

        return DB::transaction(function () use ($productId, $batchId, $locationId, $units, $status, $document): StockLedgerEntry {
            $location = $this->findLocation($locationId);
            $this->assertBatchMatchesProduct($batchId, $productId);

            $entry = $this->applyDelta(
                branchId: $location->branch_id,
                productId: $productId,
                batchId: $batchId,
                locationId: $locationId,
                status: $status,
                deltaUnits: $units,
                document: $document,
            );

            StockMoved::dispatch(
                $location->branch_id,
                $document->userId,
                $document->documentType,
                $document->documentId,
                'receive',
                $productId,
                $units,
                [$entry->id],
                $document->documentNo,
            );

            return $entry;
        });
    }

    public function issue(
        int $productId,
        int $batchId,
        int $locationId,
        int|Qty $qty,
        StockDocumentRef $document,
        string $fromStatus = StockStatus::AVAILABLE,
    ): StockLedgerEntry {
        $units = $this->positiveUnits($qty);

        if (! in_array($fromStatus, [StockStatus::AVAILABLE, StockStatus::RESERVED], true)) {
            throw new InvalidArgumentException("Stock can only be issued from available or reserved status (got [{$fromStatus}]).");
        }

        return DB::transaction(function () use ($productId, $batchId, $locationId, $units, $fromStatus, $document): StockLedgerEntry {
            $location = $this->findLocation($locationId);
            $batch = $this->assertBatchMatchesProduct($batchId, $productId);

            if ($batch->isBlocked()) {
                throw new DomainException("Batch [{$batch->batch_code}] is blocked and cannot be issued.");
            }

            if ($batch->isExpired($document->postedAt)) {
                throw new DomainException("Batch [{$batch->batch_code}] is expired (expiry {$batch->expiry_date->toDateString()}) and cannot be issued.");
            }

            $entry = $this->applyDelta(
                branchId: $location->branch_id,
                productId: $productId,
                batchId: $batchId,
                locationId: $locationId,
                status: $fromStatus,
                deltaUnits: -$units,
                document: $document,
            );

            StockMoved::dispatch(
                $location->branch_id,
                $document->userId,
                $document->documentType,
                $document->documentId,
                'issue',
                $productId,
                -$units,
                [$entry->id],
                $document->documentNo,
            );

            return $entry;
        });
    }

    public function reserve(
        int $productId,
        int|Qty $qty,
        int $branchId,
        StockDocumentRef $document,
        ?CarbonInterface $asOf = null,
    ): StockReservation {
        $units = $this->positiveUnits($qty);
        $asOfDate = ($asOf !== null ? CarbonImmutable::instance($asOf) : CarbonImmutable::now('Africa/Addis_Ababa'))
            ->startOfDay()
            ->toDateString();

        return DB::transaction(function () use ($productId, $units, $branchId, $document, $asOfDate): StockReservation {
            /** @var list<object{id: int, batch_id: int, location_id: int, quantity_units: int, expiry_date: string}> $candidates */
            $candidates = DB::table('stock_balances')
                ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
                ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
                ->join('zones', 'zones.id', '=', 'locations.zone_id')
                ->where('stock_balances.branch_id', $branchId)
                ->where('stock_balances.product_id', $productId)
                ->where('stock_balances.status', StockStatus::AVAILABLE)
                ->where('stock_balances.quantity_units', '>', 0)
                ->whereNull('batches.blocked_at')
                ->whereDate('batches.expiry_date', '>', $asOfDate)
                ->where('locations.status', Location::STATUS_ACTIVE)
                ->whereNotIn('zones.type', [
                    Zone::TYPE_QUARANTINE,
                    Zone::TYPE_EXPIRED_HOLD,
                    Zone::TYPE_RETURNS,
                    Zone::TYPE_EMPTIES,
                ])
                ->orderBy('batches.expiry_date')
                ->orderBy('locations.pick_priority')
                ->orderBy('batches.id')
                ->orderBy('locations.id')
                ->select([
                    'stock_balances.id',
                    'stock_balances.batch_id',
                    'stock_balances.location_id',
                    'stock_balances.quantity_units',
                    'batches.expiry_date',
                ])
                ->lockForUpdate()
                ->get()
                ->all();

            $remaining = $units;
            $lines = [];
            $ledgerIds = [];

            foreach ($candidates as $candidate) {
                if ($remaining <= 0) {
                    break;
                }

                $available = (int) $candidate->quantity_units;
                if ($available <= 0) {
                    continue;
                }

                $take = min($remaining, $available);
                $batchId = (int) $candidate->batch_id;
                $locationId = (int) $candidate->location_id;

                $debit = $this->applyDelta(
                    branchId: $branchId,
                    productId: $productId,
                    batchId: $batchId,
                    locationId: $locationId,
                    status: StockStatus::AVAILABLE,
                    deltaUnits: -$take,
                    document: $document,
                );

                $credit = $this->applyDelta(
                    branchId: $branchId,
                    productId: $productId,
                    batchId: $batchId,
                    locationId: $locationId,
                    status: StockStatus::RESERVED,
                    deltaUnits: $take,
                    document: $document,
                );

                $ledgerIds[] = $debit->id;
                $ledgerIds[] = $credit->id;

                $lines[] = new StockAllocationLine(
                    branchId: $branchId,
                    productId: $productId,
                    batchId: $batchId,
                    locationId: $locationId,
                    qtyUnits: $take,
                    expiryDate: substr((string) $candidate->expiry_date, 0, 10),
                    debitLedgerId: $debit->id,
                    creditLedgerId: $credit->id,
                );

                $remaining -= $take;
            }

            if ($remaining > 0) {
                throw new DomainException(
                    "Insufficient sellable non-expired stock for product #{$productId} in branch #{$branchId}: short by {$remaining} unit(s)."
                );
            }

            StockMoved::dispatch(
                $branchId,
                $document->userId,
                $document->documentType,
                $document->documentId,
                'reserve',
                $productId,
                $units,
                $ledgerIds,
                $document->documentNo,
            );

            return new StockReservation(
                branchId: $branchId,
                productId: $productId,
                document: $document,
                lines: $lines,
            );
        });
    }

    /**
     * @return list<StockLedgerEntry>
     */
    public function release(
        StockReservation $reservation,
        ?string $reason = null,
        ?User $user = null,
    ): array {
        return DB::transaction(function () use ($reservation, $reason, $user): array {
            $releaseDoc = new StockDocumentRef(
                documentType: $reservation->document->documentType,
                documentId: $reservation->document->documentId,
                documentNo: $reservation->document->documentNo,
                userId: $user !== null ? $user->id : $reservation->document->userId,
                reason: $reason ?? 'Reservation released',
            );

            $entries = [];
            $ledgerIds = [];

            foreach ($reservation->lines as $line) {
                $debit = $this->applyDelta(
                    branchId: $line->branchId,
                    productId: $line->productId,
                    batchId: $line->batchId,
                    locationId: $line->locationId,
                    status: StockStatus::RESERVED,
                    deltaUnits: -$line->qtyUnits,
                    document: $releaseDoc,
                );

                $credit = $this->applyDelta(
                    branchId: $line->branchId,
                    productId: $line->productId,
                    batchId: $line->batchId,
                    locationId: $line->locationId,
                    status: StockStatus::AVAILABLE,
                    deltaUnits: $line->qtyUnits,
                    document: $releaseDoc,
                );

                $entries[] = $debit;
                $entries[] = $credit;
                $ledgerIds[] = $debit->id;
                $ledgerIds[] = $credit->id;
            }

            StockMoved::dispatch(
                $reservation->branchId,
                $releaseDoc->userId,
                $releaseDoc->documentType,
                $releaseDoc->documentId,
                'release',
                $reservation->productId,
                $reservation->totalUnits(),
                $ledgerIds,
                $releaseDoc->documentNo,
            );

            return $entries;
        });
    }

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
    ): array {
        $units = $this->positiveUnits($qty);
        $this->assertValidStatus($fromStatus);
        $this->assertValidStatus($toStatus);

        if ($fromStatus === $toStatus) {
            throw new InvalidArgumentException("Source and destination stock statuses must differ (both [{$fromStatus}]).");
        }

        return DB::transaction(function () use ($productId, $batchId, $locationId, $fromStatus, $toStatus, $units, $document): array {
            $location = $this->findLocation($locationId);
            $this->assertBatchMatchesProduct($batchId, $productId);

            $out = $this->applyDelta(
                branchId: $location->branch_id,
                productId: $productId,
                batchId: $batchId,
                locationId: $locationId,
                status: $fromStatus,
                deltaUnits: -$units,
                document: $document,
            );

            $in = $this->applyDelta(
                branchId: $location->branch_id,
                productId: $productId,
                batchId: $batchId,
                locationId: $locationId,
                status: $toStatus,
                deltaUnits: $units,
                document: $document,
            );

            StockMoved::dispatch(
                $location->branch_id,
                $document->userId,
                $document->documentType,
                $document->documentId,
                'change_status',
                $productId,
                $units,
                [$out->id, $in->id],
                $document->documentNo,
            );

            return ['out' => $out, 'in' => $in];
        });
    }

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
    ): array {
        $units = $this->positiveUnits($qty);
        $this->assertValidStatus($status);

        if ($fromLocationId === $toLocationId) {
            throw new InvalidArgumentException('Source and destination locations must differ for a transfer.');
        }

        return DB::transaction(function () use ($productId, $batchId, $fromLocationId, $toLocationId, $units, $status, $document): array {
            $fromLoc = $this->findLocation($fromLocationId);
            $toLoc = $this->findLocation($toLocationId);

            if ($fromLoc->branch_id !== $toLoc->branch_id) {
                throw new DomainException('StockService::transfer() operates within a single branch; cross-branch transfers require an approved inter-branch transfer.');
            }

            $this->assertBatchMatchesProduct($batchId, $productId);

            $out = $this->applyDelta(
                branchId: $fromLoc->branch_id,
                productId: $productId,
                batchId: $batchId,
                locationId: $fromLocationId,
                status: $status,
                deltaUnits: -$units,
                document: $document,
            );

            $in = $this->applyDelta(
                branchId: $toLoc->branch_id,
                productId: $productId,
                batchId: $batchId,
                locationId: $toLocationId,
                status: $status,
                deltaUnits: $units,
                document: $document,
            );

            StockMoved::dispatch(
                $fromLoc->branch_id,
                $document->userId,
                $document->documentType,
                $document->documentId,
                'transfer',
                $productId,
                $units,
                [$out->id, $in->id],
                $document->documentNo,
            );

            return ['out' => $out, 'in' => $in];
        });
    }

    /**
     * @param  list<int>  $ledgerRowIds
     * @return list<StockLedgerEntry>
     */
    public function reverse(array $ledgerRowIds, string $reason, User $user): array
    {
        if ($ledgerRowIds === []) {
            throw new InvalidArgumentException('At least one stock ledger row ID is required to reverse.');
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reversal reason is required.');
        }

        return DB::transaction(function () use ($ledgerRowIds, $reason, $user): array {
            /** @var list<StockLedgerEntry> $originals */
            $originals = StockLedgerEntry::withoutGlobalScopes()
                ->whereIn('id', $ledgerRowIds)
                ->orderBy('id')
                ->get()
                ->all();

            if (count($originals) !== count(array_unique($ledgerRowIds))) {
                throw new DomainException('One or more stock ledger rows were not found.');
            }

            $alreadyReversed = StockLedgerEntry::withoutGlobalScopes()
                ->whereIn('reversal_of_id', $ledgerRowIds)
                ->pluck('reversal_of_id')
                ->all();

            if ($alreadyReversed !== []) {
                throw new DomainException('Stock ledger row(s) ['.implode(', ', $alreadyReversed).'] have already been reversed.');
            }

            $reversals = [];
            $reversalIds = [];
            $branchId = $originals[0]->branch_id;
            $productId = $originals[0]->product_id;
            $docType = $originals[0]->document_type;
            $docId = $originals[0]->document_id;
            $docNo = $originals[0]->document_no;
            $netUnits = 0;

            foreach ($originals as $orig) {
                $offsetDelta = -$orig->qty_delta_units;
                $docRef = new StockDocumentRef(
                    documentType: $orig->document_type,
                    documentId: $orig->document_id,
                    documentNo: $orig->document_no,
                    userId: $user->id,
                    reason: $reason,
                );

                $rev = $this->applyDelta(
                    branchId: $orig->branch_id,
                    productId: $orig->product_id,
                    batchId: $orig->batch_id,
                    locationId: $orig->location_id,
                    status: $orig->status,
                    deltaUnits: $offsetDelta,
                    document: $docRef,
                    reversalOfId: $orig->id,
                );

                $reversals[] = $rev;
                $reversalIds[] = $rev->id;
                $netUnits += $offsetDelta;
            }

            StockMoved::dispatch(
                $branchId,
                $user->id,
                $docType,
                $docId,
                'reverse',
                $productId,
                $netUnits,
                $reversalIds,
                $docNo,
            );

            return $reversals;
        });
    }

    public function balanceUnits(int $branchId, int $productId, ?string $status = StockStatus::AVAILABLE): int
    {
        $query = DB::table('stock_balances')
            ->where('branch_id', $branchId)
            ->where('product_id', $productId);

        if ($status !== null) {
            $query->where('status', $status);
        }

        return (int) $query->sum('quantity_units');
    }

    private function applyDelta(
        int $branchId,
        int $productId,
        int $batchId,
        int $locationId,
        string $status,
        int $deltaUnits,
        StockDocumentRef $document,
        ?int $reversalOfId = null,
    ): StockLedgerEntry {
        /** @var StockBalance|null $balance */
        $balance = StockBalance::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('batch_id', $batchId)
            ->where('location_id', $locationId)
            ->where('status', $status)
            ->lockForUpdate()
            ->first();

        $current = $balance !== null ? $balance->quantity_units : 0;
        $next = $current + $deltaUnits;

        if ($next < 0) {
            throw new DomainException(
                "Insufficient stock in status [{$status}] at location #{$locationId} for product #{$productId} / batch #{$batchId} (have {$current}, delta {$deltaUnits})."
            );
        }

        if ($balance === null) {
            StockBalance::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'product_id' => $productId,
                'batch_id' => $batchId,
                'location_id' => $locationId,
                'status' => $status,
                'quantity_units' => $next,
            ]);
        } else {
            $balance->forceFill(['quantity_units' => $next])->save();
        }

        /** @var StockLedgerEntry $entry */
        $entry = StockLedgerEntry::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'product_id' => $productId,
            'batch_id' => $batchId,
            'location_id' => $locationId,
            'status' => $status,
            'qty_delta_units' => $deltaUnits,
            'document_type' => $document->documentType,
            'document_id' => $document->documentId,
            'document_no' => $document->documentNo,
            'user_id' => $document->userId,
            'posted_at' => $document->postedAt ?? CarbonImmutable::now('Africa/Addis_Ababa'),
            'reason' => $document->reason,
            'reversal_of_id' => $reversalOfId,
        ]);

        return $entry;
    }

    private function positiveUnits(int|Qty $qty): int
    {
        $units = $qty instanceof Qty ? $qty->totalUnits() : $qty;
        if ($units <= 0) {
            throw new InvalidArgumentException("Stock movement quantity must be a positive integer (got {$units}).");
        }

        return $units;
    }

    private function assertValidStatus(string $status): void
    {
        if (! in_array($status, StockStatus::ALL, true)) {
            throw new InvalidArgumentException("Invalid stock status [{$status}].");
        }
    }

    private function findLocation(int $locationId): Location
    {
        /** @var Location|null $location */
        $location = Location::withoutGlobalScopes()->find($locationId);
        if ($location === null) {
            throw new DomainException("Warehouse location #{$locationId} not found.");
        }

        return $location;
    }

    private function assertBatchMatchesProduct(int $batchId, int $productId): Batch
    {
        /** @var Batch|null $batch */
        $batch = Batch::query()->find($batchId);
        if ($batch === null) {
            throw new DomainException("Batch #{$batchId} not found.");
        }

        if ($batch->product_id !== $productId) {
            throw new DomainException("Batch #{$batchId} belongs to product #{$batch->product_id}, not #{$productId}.");
        }

        return $batch;
    }
}
