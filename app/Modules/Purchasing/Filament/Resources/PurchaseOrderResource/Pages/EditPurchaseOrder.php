<?php

namespace App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use App\Modules\Purchasing\Models\PurchaseOrder;
use Filament\Resources\Pages\EditRecord;

class EditPurchaseOrder extends EditRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function afterSave(): void
    {
        if ($this->record instanceof PurchaseOrder) {
            app(PurchaseOrderServiceContract::class)->recalculateTotals($this->record);
        }
    }
}
