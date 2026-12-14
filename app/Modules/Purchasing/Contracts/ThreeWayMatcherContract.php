<?php

namespace App\Modules\Purchasing\Contracts;

use App\Models\User;
use App\Modules\Purchasing\DTOs\ThreeWayMatchResultDTO;
use App\Modules\Purchasing\Models\SupplierInvoice;

interface ThreeWayMatcherContract
{
    public function evaluate(SupplierInvoice $invoice): ThreeWayMatchResultDTO;

    public function match(SupplierInvoice $invoice, User $matcher): ThreeWayMatchResultDTO;
}
