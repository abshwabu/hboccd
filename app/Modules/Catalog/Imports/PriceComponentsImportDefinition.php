<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\PriceComponent;
use App\Modules\Catalog\Models\Product;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Support\Rounding;
use Illuminate\Database\Eloquent\Model;

class PriceComponentsImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'catalog.price_components';
    }

    public function label(): string
    {
        return 'Price Components';
    }

    public function headers(): array
    {
        return ['product_code', 'bottler_unit_price', 'service_charge_per_case', 'effective_from', 'effective_to'];
    }

    public function sampleRow(): array
    {
        return [
            'product_code' => 'COKE-300-CR-24RB',
            'bottler_unit_price' => '434.4348',
            'service_charge_per_case' => '70.00',
            'effective_from' => '2026-01-01',
            'effective_to' => '',
        ];
    }

    public function rules(): array
    {
        return [
            'product_code' => ['required', 'string', 'exists:products,code'],
            'bottler_unit_price' => ['required', 'numeric', 'min:0'],
            'service_charge_per_case' => ['required', 'numeric', 'min:0'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['product_code'] ?? '')).'|'.($row['effective_from'] ?? '');
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $product = Product::query()->where('code', (string) $row['product_code'])->firstOrFail();

        return PriceComponent::query()->updateOrCreate(
            [
                'product_id' => $product->id,
                'effective_from' => (string) $row['effective_from'],
            ],
            [
                'bottler_unit_price' => (string) Rounding::unitPrice((string) $row['bottler_unit_price']),
                'service_charge_per_case' => (string) Rounding::money((string) $row['service_charge_per_case']),
                'effective_to' => $row['effective_to'] ?? null,
                'proposed_by' => $context->userId,
            ],
        );
    }
}
