<?php

namespace App\Modules\Parties\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Parties\Models\Outlet;
use App\Modules\Parties\Models\Route;
use Illuminate\Database\Eloquent\Model;

class RoutesImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'parties.routes';
    }

    public function label(): string
    {
        return 'Routes & Outlets';
    }

    public function isBranchScoped(): bool
    {
        return true;
    }

    public function headers(): array
    {
        return ['code', 'name', 'outlet_code', 'outlet_name', 'outlet_address'];
    }

    public function sampleRow(): array
    {
        return [
            'code' => 'SHA-R01',
            'name' => 'Shashemene Town Center',
            'outlet_code' => 'OUT-001',
            'outlet_name' => 'Central Kiosk',
            'outlet_address' => 'Main Square',
        ];
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:160'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['code'] ?? '')).'|'.strtoupper((string) ($row['outlet_code'] ?? ''));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $route = Route::query()->updateOrCreate(
            [
                'branch_id' => $context->branchId,
                'code' => (string) $row['code'],
            ],
            [
                'name' => (string) $row['name'],
                'is_active' => true,
            ],
        );

        if (($row['outlet_code'] ?? null) !== null && ($row['outlet_name'] ?? null) !== null) {
            Outlet::query()->updateOrCreate(
                [
                    'branch_id' => $context->branchId,
                    'code' => (string) $row['outlet_code'],
                ],
                [
                    'route_id' => $route->id,
                    'name' => (string) $row['outlet_name'],
                    'address' => $row['outlet_address'] ?? null,
                    'is_active' => true,
                ],
            );
        }

        return $route;
    }
}
