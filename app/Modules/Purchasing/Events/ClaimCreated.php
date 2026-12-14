<?php

namespace App\Modules\Purchasing\Events;

use App\Support\DomainEvent;

class ClaimCreated extends DomainEvent
{
    public function __construct(
        int $branchId,
        ?int $userId,
        int $claimId,
        public readonly string $claimNo,
        public readonly string $claimType,
        public readonly string $amount,
    ) {
        parent::__construct($branchId, $userId, 'claim', $claimId);
    }
}
