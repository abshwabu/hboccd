<?php

namespace App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource;
use App\Modules\Purchasing\Models\PurchaseOrder;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchaseOrder extends CreateRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $data['po_no'] = app(DocumentNumberContract::class)->next('purchase_order', (int) $branchId);
        $data['status'] = PurchaseOrder::STATUS_DRAFT;
        $data['prepared_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $record = $this->record;
        $user = auth()->user();

        if ($record instanceof PurchaseOrder) {
            app(PurchaseOrderServiceContract::class)->recalculateTotals($record);
            if ($user instanceof User) {
                app(SeparationOfDutiesContract::class)->assertAndRecord($user, SodActions::PO_PREPARE, "po:{$record->id}", $record);
            }
        }
    }
}
