<?php

namespace App\Modules\Warehouse\Filament\Resources\StockTransferResource\Pages;

use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Warehouse\Filament\Resources\StockTransferResource;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockTransfer;
use Filament\Resources\Pages\CreateRecord;

class CreateStockTransfer extends CreateRecord
{
    protected static string $resource = StockTransferResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var Location $from */
        $from = Location::withoutGlobalScopes()->findOrFail((int) $data['from_location_id']);
        /** @var Location $to */
        $to = Location::withoutGlobalScopes()->findOrFail((int) $data['to_location_id']);

        $data['branch_id'] = $from->branch_id;
        $data['from_branch_id'] = $from->branch_id;
        $data['to_branch_id'] = $to->branch_id;
        $data['status'] = StockTransfer::STATUS_DRAFT;
        $data['created_by'] = auth()->id();
        $data['transfer_no'] = app(DocumentNumberContract::class)->next('stock_transfer', $from->branch_id);

        return $data;
    }
}
