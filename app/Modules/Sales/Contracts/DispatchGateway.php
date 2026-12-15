<?php

namespace App\Modules\Sales\Contracts;

use App\Models\User;
use App\Modules\Sales\DTOs\GatePassDTO;

/**
 * Outbound dispatch and security gate-out gateway (Module 10 binds the real implementation).
 */
interface DispatchGateway
{
    /**
     * Issue a gate pass for a signed-off dispatch sheet (with QR token and load summary).
     */
    public function issueGatePass(
        int $branchId,
        int $dispatchSheetId,
        User $issuer,
        ?int $salesOrderId = null,
        ?int $salesInvoiceId = null,
    ): GatePassDTO;

    /**
     * Look up a gate pass by pass_no or scanned QR token.
     */
    public function findGatePass(string $passNoOrQr): GatePassDTO;

    /**
     * Security gate-out: enforces VehicleInspectionGate, matches vehicle/driver/load to documents
     * (blocking & raising alert on any mismatch), records departure time & odometer_out,
     * issues reserved stock via StockService, marks order released, and dispatches SaleReleased / VanLoadReleased.
     *
     * @param  array{
     *     vehicle_plate: string,
     *     driver: string,
     *     load_matched: bool,
     *     odometer_out: int,
     *     mismatch_notes?: string|null,
     * }  $verification
     */
    public function gateOut(string $passNoOrQr, array $verification, User $securityOfficer): GatePassDTO;

    /**
     * Record vehicle return odometer reading at gate-in.
     */
    public function recordGateReturn(string $passNoOrQr, int $odometerIn, User $securityOfficer): GatePassDTO;
}
