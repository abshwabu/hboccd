<?php

namespace App\Modules\Sales\Contracts;

use App\Models\User;
use App\Modules\Sales\DTOs\PickListResultDTO;
use App\Modules\Sales\DTOs\SalesOrderPickRequestDTO;

/**
 * Pick list creation contract (Module 10 implements full picking & verification;
 * Module 09 ships a default that marks picked and verified instantly only when demo_instant_dispatch is on).
 */
interface PickListFactory
{
    public function createForOrder(SalesOrderPickRequestDTO $request, User $actor): PickListResultDTO;
}
