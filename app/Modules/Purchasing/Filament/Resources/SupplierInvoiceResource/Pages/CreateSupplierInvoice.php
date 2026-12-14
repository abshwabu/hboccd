<?php

namespace App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource\Pages;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplierInvoice extends CreateRecord
{
    protected static string $resource = SupplierInvoiceResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $branchId = (int) app(BranchContextContract::class)->currentBranchId();
        $data['invoice_no'] = app(DocumentNumberContract::class)->next('bottler_invoice', $branchId);
        $data['status'] = SupplierInvoice::STATUS_REGISTERED;
        $data['registered_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record instanceof SupplierInvoice) {
            app(SupplierInvoiceServiceContract::class)->recompute($this->record);
        }
    }
}
