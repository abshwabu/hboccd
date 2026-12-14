<?php

namespace App\Modules\Sales\Contracts;

use App\Modules\Sales\Models\SalesOrder;

/**
 * Authorised collector verification contract used at goods release.
 */
interface CollectorGuard
{
    /**
     * Assert that the person collecting the goods is authorised and their ID was checked.
     */
    public function assertAuthorised(
        SalesOrder $order,
        ?string $collectorName,
        ?string $collectorIdNumber,
        bool $idChecked,
    ): void;
}
