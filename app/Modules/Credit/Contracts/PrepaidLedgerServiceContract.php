<?php

namespace App\Modules\Credit\Contracts;

use App\Models\User;
use App\Modules\Credit\Models\CustomerPrepaidEntry;

interface PrepaidLedgerServiceContract
{
    public function balance(int $branchId, int $customerId): string;

    public function deposit(
        int $branchId,
        int $customerId,
        string $amount,
        string $documentType,
        ?int $documentId,
        ?string $documentNo,
        User $actor,
        ?string $notes = null,
    ): CustomerPrepaidEntry;

    public function draw(
        int $branchId,
        int $customerId,
        string $amount,
        string $documentType,
        ?int $documentId,
        ?string $documentNo,
        User $actor,
        ?string $notes = null,
    ): CustomerPrepaidEntry;
}
