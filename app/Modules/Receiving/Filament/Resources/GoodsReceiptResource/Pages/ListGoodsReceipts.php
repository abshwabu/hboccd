<?php

namespace App\Modules\Receiving\Filament\Resources\GoodsReceiptResource\Pages;

use App\Modules\Receiving\Filament\Resources\GoodsReceiptResource;
use Filament\Resources\Pages\ListRecords;

class ListGoodsReceipts extends ListRecords
{
    protected static string $resource = GoodsReceiptResource::class;
}
