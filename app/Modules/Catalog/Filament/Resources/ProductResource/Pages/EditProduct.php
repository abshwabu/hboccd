<?php

namespace App\Modules\Catalog\Filament\Resources\ProductResource\Pages;

use App\Modules\Catalog\Filament\Resources\ProductResource;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;
}
