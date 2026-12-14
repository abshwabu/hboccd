<?php

namespace App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource\Pages;

use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Resources\Pages\EditRecord;

class EditSupplierInvoice extends EditRecord
{
    protected static string $resource = SupplierInvoiceResource::class;

    protected function afterSave(): void
    {
        if ($this->record instanceof SupplierInvoice) {
            app(SupplierInvoiceServiceContract::class)->recompute($this->record);
        }
    }
}
