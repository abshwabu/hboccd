<?php

namespace App\Modules\Catalog\Filament\Resources\ProductCategoryResource\Pages;

use App\Modules\Catalog\Filament\Resources\ProductCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditProductCategory extends EditRecord
{
    protected static string $resource = ProductCategoryResource::class;
}
