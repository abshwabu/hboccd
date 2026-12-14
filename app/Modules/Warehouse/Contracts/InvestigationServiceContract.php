<?php

namespace App\Modules\Warehouse\Contracts;

use App\Modules\Warehouse\Models\Investigation;

interface InvestigationServiceContract
{
    /**
     * Open a variance investigation in Module 07 and notify the assigned owner.
     */
    public function open(
        int $branchId,
        string $sourceType,
        int $sourceId,
        ?int $ownerId = null,
        string $ownerRole = 'Operations Manager',
        int $dueHours = 24,
        ?string $title = null,
        ?string $body = null,
    ): Investigation;
}
