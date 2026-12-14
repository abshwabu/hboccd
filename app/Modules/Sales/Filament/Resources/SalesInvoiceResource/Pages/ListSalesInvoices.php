<?php

namespace App\Modules\Sales\Filament\Resources\SalesInvoiceResource\Pages;

use App\Modules\Sales\Filament\Resources\SalesInvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListSalesInvoices extends ListRecords
{
    protected static string $resource = SalesInvoiceResource::class;
}
