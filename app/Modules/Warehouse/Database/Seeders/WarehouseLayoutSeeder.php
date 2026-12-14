<?php

namespace App\Modules\Warehouse\Database\Seeders;

use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\Zone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class WarehouseLayoutSeeder extends Seeder
{
    public function run(): void
    {
        $branchIds = DB::table('branches')->pluck('id')->all();

        $zoneSpecs = [
            ['code' => 'MAIN', 'name' => 'Main Full-Goods Store', 'type' => Zone::TYPE_MAIN],
            ['code' => 'SUB', 'name' => 'Sub-Main Picking Store', 'type' => Zone::TYPE_SUB_MAIN],
            ['code' => 'RCV', 'name' => 'Receiving Dock', 'type' => Zone::TYPE_RECEIVING],
            ['code' => 'BAY', 'name' => 'Loading Bay', 'type' => Zone::TYPE_LOADING_BAY],
            ['code' => 'QRT', 'name' => 'Quarantine Hold', 'type' => Zone::TYPE_QUARANTINE],
            ['code' => 'EMP', 'name' => 'Empties Yard', 'type' => Zone::TYPE_EMPTIES],
            ['code' => 'EXP', 'name' => 'Expired Stock Hold', 'type' => Zone::TYPE_EXPIRED_HOLD],
            ['code' => 'RET', 'name' => 'Customer Returns Bay', 'type' => Zone::TYPE_RETURNS],
        ];

        $locationSpecs = [
            // Main store racks (24,000 units = 1,000 cases of 24)
            ['zone' => 'MAIN', 'code' => 'A-01-1', 'aisle' => 'A', 'rack' => '01', 'level' => '1', 'cap' => 24000, 'stack' => 6, 'prio' => 10, 'rule' => ['allow_mixed_skus' => false, 'allow_mixed_batches' => false]],
            ['zone' => 'MAIN', 'code' => 'A-01-2', 'aisle' => 'A', 'rack' => '01', 'level' => '2', 'cap' => 24000, 'stack' => 6, 'prio' => 20, 'rule' => ['allow_mixed_skus' => false, 'allow_mixed_batches' => false]],
            ['zone' => 'MAIN', 'code' => 'A-02-1', 'aisle' => 'A', 'rack' => '02', 'level' => '1', 'cap' => 24000, 'stack' => 6, 'prio' => 30, 'rule' => ['allow_mixed_skus' => false, 'allow_mixed_batches' => false]],
            ['zone' => 'MAIN', 'code' => 'A-03-2', 'aisle' => 'A', 'rack' => '03', 'level' => '2', 'cap' => 24000, 'stack' => 6, 'prio' => 40, 'rule' => ['allow_mixed_skus' => false, 'allow_mixed_batches' => true]],
            ['zone' => 'MAIN', 'code' => 'B-01-1', 'aisle' => 'B', 'rack' => '01', 'level' => '1', 'cap' => 24000, 'stack' => 5, 'prio' => 50, 'rule' => ['allow_mixed_skus' => false, 'allow_mixed_batches' => false]],
            // Sub-main fast picking
            ['zone' => 'SUB', 'code' => 'SUB-01-1', 'aisle' => 'S', 'rack' => '01', 'level' => '1', 'cap' => 12000, 'stack' => 4, 'prio' => 5, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            // Operational zones
            ['zone' => 'RCV', 'code' => 'RCV-01', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 60000, 'stack' => 6, 'prio' => 900, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            ['zone' => 'BAY', 'code' => 'BAY-01', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 48000, 'stack' => 5, 'prio' => 910, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            ['zone' => 'BAY', 'code' => 'BAY-02', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 48000, 'stack' => 5, 'prio' => 920, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            ['zone' => 'QRT', 'code' => 'QRT-01', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 12000, 'stack' => 4, 'prio' => 950, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            ['zone' => 'EMP', 'code' => 'EMP-01', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 120000, 'stack' => 8, 'prio' => 960, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            ['zone' => 'EXP', 'code' => 'EXP-01', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 12000, 'stack' => 4, 'prio' => 970, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
            ['zone' => 'RET', 'code' => 'RET-01', 'aisle' => null, 'rack' => null, 'level' => null, 'cap' => 12000, 'stack' => 4, 'prio' => 980, 'rule' => ['allow_mixed_skus' => true, 'allow_mixed_batches' => true]],
        ];

        foreach ($branchIds as $branchId) {
            $zoneIds = [];

            foreach ($zoneSpecs as $spec) {
                /** @var Zone $zone */
                $zone = Zone::withoutGlobalScopes()->updateOrCreate(
                    ['branch_id' => (int) $branchId, 'code' => $spec['code']],
                    [
                        'name' => $spec['name'],
                        'type' => $spec['type'],
                        'is_active' => true,
                    ],
                );
                $zoneIds[$spec['code']] = $zone->id;
            }

            foreach ($locationSpecs as $loc) {
                Location::withoutGlobalScopes()->updateOrCreate(
                    ['branch_id' => (int) $branchId, 'code' => $loc['code']],
                    [
                        'zone_id' => $zoneIds[$loc['zone']],
                        'aisle' => $loc['aisle'],
                        'rack' => $loc['rack'],
                        'level' => $loc['level'],
                        'capacity_units' => $loc['cap'],
                        'max_stack_height' => $loc['stack'],
                        'pick_priority' => $loc['prio'],
                        'status' => Location::STATUS_ACTIVE,
                        'shareable_rule' => $loc['rule'],
                    ],
                );
            }
        }
    }
}
