<?php

namespace App\Modules\Catalog\Policies;

use App\Modules\Core\Contracts\AccessServiceContract;

class PriceCatalogPolicy extends CatalogResourcePolicy
{
    public function __construct(AccessServiceContract $access)
    {
        parent::__construct($access, 'price_lists');
    }
}
