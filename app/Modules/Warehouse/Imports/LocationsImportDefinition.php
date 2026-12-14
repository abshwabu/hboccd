<?php

namespace App\Modules\Warehouse\Imports;

use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\Zone;
use Illuminate\Database\Eloquent\Model;

class LocationsImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'warehouse.locations';
    }

    public function label(): string
    {
        return 'Warehouse Zones & Locations';
    }

    public function isBranchScoped(): bool
    {
        return true;
    }

    public function headers(): array
    {
        return [
            'zone_code',
            'zone_name',
            'zone_type',
            'code',
            'aisle',
            'rack',
            'level',
            'capacity_units',
            'max_stack_height',
            'pick_priority',
            'status',
            'allow_mixed_skus',
            'allow_mixed_batches',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'zone_code' => 'MAIN',
            'zone_name' => 'Main Full-Goods Store',
            'zone_type' => Zone::TYPE_MAIN,
            'code' => 'A-03-2',
            'aisle' => 'A',
            'rack' => '03',
            'level' => '2',
            'capacity_units' => 24000,
            'max_stack_height' => 6,
            'pick_priority' => 40,
            'status' => Location::STATUS_ACTIVE,
            'allow_mixed_skus' => '0',
            'allow_mixed_batches' => '1',
        ];
    }

    public function rules(): array
    {
        return [
            'zone_code' => ['required', 'string', 'max:40'],
            'zone_name' => ['required', 'string', 'max:160'],
            'zone_type' => ['required', 'in:main,sub_main,receiving,loading_bay,quarantine,empties,expired_hold,returns'],
            'code' => ['required', 'string', 'max:60'],
            'capacity_units' => ['nullable', 'integer', 'min:0'],
            'max_stack_height' => ['nullable', 'integer', 'min:1'],
            'pick_priority' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive,blocked'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper((string) ($row['code'] ?? ''));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        /** @var Zone $zone */
        $zone = Zone::query()->updateOrCreate(
            [
                'branch_id' => $context->branchId,
                'code' => (string) $row['zone_code'],
            ],
            [
                'name' => (string) $row['zone_name'],
                'type' => (string) $row['zone_type'],
                'is_active' => true,
            ],
        );

        $allowMixedSkus = in_array(strtolower((string) ($row['allow_mixed_skus'] ?? '0')), ['1', 'true', 'yes', 'y'], true);
        $allowMixedBatches = in_array(strtolower((string) ($row['allow_mixed_batches'] ?? '0')), ['1', 'true', 'yes', 'y'], true);

        return Location::query()->updateOrCreate(
            [
                'branch_id' => $context->branchId,
                'code' => (string) $row['code'],
            ],
            [
                'zone_id' => $zone->id,
                'aisle' => $row['aisle'] ?? null,
                'rack' => $row['rack'] ?? null,
                'level' => $row['level'] ?? null,
                'capacity_units' => (int) ($row['capacity_units'] ?? 0),
                'max_stack_height' => isset($row['max_stack_height']) ? (int) $row['max_stack_height'] : null,
                'pick_priority' => (int) ($row['pick_priority'] ?? 100),
                'status' => $row['status'] ?? Location::STATUS_ACTIVE,
                'shareable_rule' => [
                    'allow_mixed_skus' => $allowMixedSkus,
                    'allow_mixed_batches' => $allowMixedBatches,
                ],
            ],
        );
    }

    public function reconcile(array $sourceRows, ImportContext $context): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn (array $r): string => (string) ($r['code'] ?? ''),
            $sourceRows,
        ))));

        return [
            'source_count' => count($codes),
            'imported_count' => $codes === [] ? 0 : Location::query()->whereIn('code', $codes)->count(),
        ];
    }
}
