<?php

namespace App\Modules\Parties\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Models\SupplierPlant;
use Illuminate\Database\Eloquent\Model;

class SuppliersImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'parties.suppliers';
    }

    public function label(): string
    {
        return 'Suppliers & Plants';
    }

    public function headers(): array
    {
        return ['code', 'name', 'type', 'contact', 'terms', 'plant_code', 'plant_name', 'plant_location'];
    }

    public function sampleRow(): array
    {
        return [
            'code' => 'EABSC',
            'name' => 'East Africa Bottling S.C.',
            'type' => Supplier::TYPE_BOTTLER,
            'contact' => 'Addis Ababa, Ethiopia',
            'terms' => 'Per bottler invoice agreement',
            'plant_code' => 'AA',
            'plant_name' => 'Addis Ababa Plant',
            'plant_location' => 'Addis Ababa',
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'in:bottler,plant,other'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['code'] ?? '')).'|'.strtoupper((string) ($row['plant_code'] ?? ''));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $supplier = Supplier::query()->updateOrCreate(
            ['code' => (string) $row['code']],
            [
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'contact' => $row['contact'] ?? null,
                'terms' => $row['terms'] ?? null,
                'is_active' => true,
            ],
        );

        if (($row['plant_code'] ?? null) !== null && ($row['plant_name'] ?? null) !== null) {
            SupplierPlant::query()->updateOrCreate(
                [
                    'supplier_id' => $supplier->id,
                    'code' => (string) $row['plant_code'],
                ],
                [
                    'name' => (string) $row['plant_name'],
                    'location' => $row['plant_location'] ?? null,
                    'is_active' => true,
                ],
            );
        }

        return $supplier;
    }
}
