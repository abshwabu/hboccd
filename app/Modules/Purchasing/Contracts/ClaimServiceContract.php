<?php

namespace App\Modules\Purchasing\Contracts;

use App\Models\User;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\CreditNote;
use Carbon\CarbonInterface;

interface ClaimServiceContract
{
    /**
     * Entry point called by Module 06 (Receiving) when a GRN discrepancy requires a bottler claim.
     *
     * @param  list<string>  $batchCodes
     */
    public function createFromDiscrepancy(
        int $branchId,
        int $supplierId,
        string $claimType,
        string $amount,
        CarbonInterface|string $deliveryDate,
        ?int $grnId = null,
        ?int $poId = null,
        ?int $supplierInvoiceId = null,
        ?int $productId = null,
        int $qtyCases = 0,
        array $batchCodes = [],
        ?User $user = null,
        ?string $notes = null,
    ): Claim;

    public function submit(Claim $claim, User $user): Claim;

    public function accept(Claim $claim, User $user): Claim;

    public function reject(Claim $claim, User $user, string $reason): Claim;

    public function recordCreditNote(
        int $branchId,
        int $supplierId,
        string $creditNoteNo,
        string $amount,
        CarbonInterface|string $creditDate,
        ?int $appliedToInvoiceId = null,
        ?int $claimId = null,
        ?User $user = null,
        ?string $notes = null,
    ): CreditNote;
}
