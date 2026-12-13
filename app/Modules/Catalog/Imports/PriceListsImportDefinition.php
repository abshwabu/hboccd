<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\PriceListItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Support\Rounding;
use Illuminate\Database\Eloquent\Model;

class PriceListsImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'catalog.price_lists';
    }

    public function label(): string
    {
        return 'Price Lists & Items';
    }

    public function headers(): array
    {
        return ['price_list_name', 'channel', 'tier_code', 'product_code', 'min_qty_cases', 'price_pre_vat', 'effective_from', 'effective_to'];
    }

    public function sampleRow(): array
    {
        return [
            'price_list_name' => 'Standard Depot Price List',
            'channel' => PriceList::CHANNEL_STANDARD,
            'tier_code' => '',
            'product_code' => 'COKE-300-CR-24RB',
            'min_qty_cases' => 1,
            'price_pre_vat' => '643.0400',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ];
    }

    public function rules(): array
    {
        return [
            'price_list_name' => ['required', 'string', 'max:120'],
            'channel' => ['required', 'in:standard,van,tier'],
            'tier_code' => ['nullable', 'string', 'max:40'],
            'product_code' => ['required', 'string', 'exists:products,code'],
            'min_qty_cases' => ['required', 'integer', 'min:1'],
            'price_pre_vat' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return implode('|', [
            strtolower((string) ($row['price_list_name'] ?? '')),
            strtoupper((string) ($row['product_code'] ?? '')),
            (string) ($row['min_qty_cases'] ?? '1'),
            (string) ($row['effective_from'] ?? ''),
        ]);
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $priceList = PriceList::query()->firstOrCreate(
            ['name' => (string) $row['price_list_name']],
            [
                'channel' => (string) $row['channel'],
                'tier_code' => $row['tier_code'] ?? null,
                'is_active' => true,
            ],
        );

        $product = Product::query()->where('code', (string) $row['product_code'])->firstOrFail();

        return PriceListItem::query()->updateOrCreate(
            [
                'price_list_id' => $priceList->id,
                'product_id' => $product->id,
                'min_qty_cases' => (int) $row['min_qty_cases'],
                'effective_from' => (string) $row['effective_from'],
            ],
            [
                'price_pre_vat' => (string) Rounding::unitPrice((string) $row['price_pre_vat']),
                'effective_to' => $row['effective_to'] ?? null,
                'proposed_by' => $context->userId,
            ],
        );
    }
}
