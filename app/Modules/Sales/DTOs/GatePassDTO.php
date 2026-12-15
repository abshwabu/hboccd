<?php

namespace App\Modules\Sales\DTOs;

final readonly class GatePassDTO
{
    /**
     * @param  array<string, mixed>  $loadSummary
     */
    public function __construct(
        public int $id,
        public int $branchId,
        public string $passNo,
        public string $qrToken,
        public ?int $dispatchSheetId,
        public ?int $salesOrderId,
        public ?int $salesInvoiceId,
        public string $vehiclePlate,
        public string $driver,
        public array $loadSummary,
        public string $status,
        public ?int $odometerOut,
        public ?int $odometerIn,
        public ?int $securityUserId,
        public ?string $releasedAt,
    ) {}
}
