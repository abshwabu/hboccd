<?php

namespace App\Modules\Core\Events;

use App\Support\DomainEvent;

class DocumentReversed extends DomainEvent
{
    public function __construct(
        ?int $branch_id,
        ?int $user_id,
        string $source_type,
        int|string $source_id,
        public readonly int $reversal_id,
        public readonly string $reason,
        public readonly ?int $approved_by = null,
    ) {
        parent::__construct($branch_id, $user_id, $source_type, $source_id);
    }
}
