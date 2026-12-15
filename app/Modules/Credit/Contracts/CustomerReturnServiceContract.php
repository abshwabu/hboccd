<?php

namespace App\Modules\Credit\Contracts;

use App\Models\User;
use App\Modules\Credit\Models\CustomerReturn;
use Carbon\CarbonInterface;

interface CustomerReturnServiceContract
{
    /**
     * Request a customer return within returns_window_hours with mandatory evidence attachments.
     *
     * @param  list<string>  $evidenceAttachments
     * @param  list<array{product_id: int, batch_id: int, qty_units: int, line_credit_etb: string}>  $lines
     */
    public function requestReturn(
        int $branchId,
        int $customerId,
        int $invoiceId,
        string $reason,
        array $evidenceAttachments,
        array $lines,
        User $creator,
        ?CarbonInterface $reportedAt = null,
        ?string $notes = null,
    ): CustomerReturn;

    public function approveReturn(CustomerReturn $return, User $supervisor): CustomerReturn;

    public function rejectReturn(CustomerReturn $return, User $supervisor, string $reason): CustomerReturn;

    public function receiveIntoQuarantine(
        CustomerReturn $return,
        int $returnsZoneLocationId,
        User $storekeeper,
    ): CustomerReturn;

    public function recordQualityDecision(
        CustomerReturn $return,
        string $decision,
        User $qualityOfficer,
        ?string $notes = null,
    ): CustomerReturn;

    /**
     * Issue credit note after quality decision, reducing invoice balance or crediting prepaid ledger.
     */
    public function issueCreditNote(
        CustomerReturn $return,
        User $financeUser,
        string $target = 'invoice_balance',
    ): CustomerReturn;
}
