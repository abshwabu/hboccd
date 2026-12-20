<?php

namespace App\Modules\Fleet\Imports;

use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use Illuminate\Database\Eloquent\Model;

class VehiclesImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'fleet.vehicles';
    }

    public function label(): string
    {
        return 'Fleet Vehicles Register';
    }

    public function isBranchScoped(): bool
    {
        return true;
    }

    public function headers(): array
    {
        return [
            'plate',
            'type',
            'make_model',
            'capacity_units',
            'capacity_kg',
            'weight_limit_kg',
            'odometer_km',
            'insurance_expires_on',
            'roadworthiness_expires_on',
            'status',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'plate' => 'ET-3-10001',
            'type' => 'van',
            'make_model' => 'Isuzu NPR',
            'capacity_units' => 3600,
            'capacity_kg' => '4500.00',
            'weight_limit_kg' => '5000.00',
            'odometer_km' => 12500,
            'insurance_expires_on' => '2027-06-30',
            'roadworthiness_expires_on' => '2027-06-30',
            'status' => Vehicle::STATUS_ACTIVE,
        ];
    }

    public function rules(): array
    {
        return [
            'plate' => ['required', 'string', 'max:32'],
            'type' => ['required', 'in:van,truck,delivery,pickup,other'],
            'make_model' => ['required', 'string', 'max:120'],
            'capacity_units' => ['nullable', 'integer', 'min:0'],
            'capacity_kg' => ['nullable', 'numeric', 'min:0'],
            'weight_limit_kg' => ['nullable', 'numeric', 'min:0'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
            'insurance_expires_on' => ['nullable', 'date'],
            'roadworthiness_expires_on' => ['nullable', 'date'],
            'status' => ['nullable', 'in:active,in_service,maintenance,retired'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['plate'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        return Vehicle::withoutGlobalScopes()->updateOrCreate(
            [
                'branch_id' => $context->branchId,
                'plate' => strtoupper(trim((string) $row['plate'])),
            ],
            [
                'type' => (string) $row['type'],
                'make_model' => (string) $row['make_model'],
                'capacity_units' => (int) ($row['capacity_units'] ?? 0),
                'capacity_kg' => (string) ($row['capacity_kg'] ?? '0.00'),
                'weight_limit_kg' => (string) ($row['weight_limit_kg'] ?? '0.00'),
                'odometer_km' => (int) ($row['odometer_km'] ?? 0),
                'insurance_expires_on' => $row['insurance_expires_on'] ?: null,
                'roadworthiness_expires_on' => $row['roadworthiness_expires_on'] ?: null,
                'status' => $row['status'] ?: Vehicle::STATUS_ACTIVE,
            ],
        );
    }

    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        $plates = array_values(array_unique(array_map(
            fn (array $r): string => $this->naturalKey($r),
            $sourceRows,
        )));

        $imported = $plates === []
            ? 0
            : Vehicle::withoutGlobalScopes()
                ->where('branch_id', $context->branchId)
                ->whereIn('plate', $plates)
                ->count();

        return [
            'rows_in_file' => count($sourceRows),
            'rows_imported' => $imported,
            'file_total' => (string) count($plates),
            'system_total' => (string) $imported,
        ];
    }
}
