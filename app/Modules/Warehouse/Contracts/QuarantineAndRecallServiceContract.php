<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\DestructionCertificate;
use App\Modules\Warehouse\Models\QuarantineCase;
use Carbon\CarbonInterface;

interface QuarantineAndRecallServiceContract
{
    public function openQuarantineCase(
        int $branchId,
        string $source,
        int $productId,
        int $batchId,
        int $qtyUnits,
        int $locationId,
        ?string $notes,
        User $user,
    ): QuarantineCase;

    /**
     * Quality and Safety Officer decides a quarantine case:
     * - restock: moves back to available only if intact and in-date
     * - claim: links a supplier claim via ClaimServiceContract
     * - destroy: opens a draft DestructionCertificate
     */
    public function decideQuarantineCase(
        QuarantineCase $case,
        string $decision,
        User $qualityOfficer,
        ?string $notes = null,
        ?int $supplierId = null,
    ): QuarantineCase;

    /**
     * Create a destruction certificate directly or from a quarantine case.
     *
     * @param  list<array{product_id: int, batch_id: int, location_id: int, qty_units: int, from_status?: string}>  $lines
     */
    public function createDestructionCertificate(
        int $branchId,
        string $reason,
        array $lines,
        ?string $notes,
        User $user,
    ): DestructionCertificate;

    /**
     * Require two distinct authorised witnesses and post destruction -> writes stock to written_off.
     */
    public function signAndPostDestruction(
        DestructionCertificate $certificate,
        User $witness1,
        User $witness2,
        User $poster,
    ): DestructionCertificate;

    /**
     * Nightly job helper: move all expired available stock in a branch to the expired_hold zone
     * (status = quarantine) and alert Warehouse/Quality/GM.
     */
    public function moveExpiredStockToHold(int $branchId, ?CarbonInterface $asOf = null): int;

    /**
     * Recall a batch: sets batches.blocked_at, isolates available stock to quarantine across branches,
     * and returns affected customers, routes, and outbound documents recorded in stock_ledger.
     *
     * @return array{
     *     batch_id: int,
     *     batch_code: string,
     *     isolated_units: int,
     *     affected_documents: list<array{document_type: string, document_id: int, document_no: string|null, qty_units: int, posted_at: string|null, customer_name: string|null, route_name: string|null}>,
     * }
     */
    public function recallBatch(int $batchId, string $reason, User $actor): array;
}
