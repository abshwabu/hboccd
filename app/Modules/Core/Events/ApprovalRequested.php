<?php

namespace App\Modules\Core\Events;

use App\Support\DomainEvent;

class ApprovalRequested extends DomainEvent
{
    public function __construct(
        ?int $branch_id,
        ?int $user_id,
        string $source_type,
        int|string $source_id,
        public readonly int $approval_request_id,
        public readonly string $value,
    ) {
        parent::__construct($branch_id, $user_id, $source_type, $source_id);
    }
}
