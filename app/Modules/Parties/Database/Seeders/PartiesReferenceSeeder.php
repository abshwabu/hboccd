<?php

namespace App\Modules\Parties\Database\Seeders;

use App\Modules\Parties\Models\Bank;
use App\Modules\Parties\Models\ReasonCode;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Models\SupplierPlant;
use Illuminate\Database\Seeder;

class PartiesReferenceSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Official Coca-Cola Bottler in Ethiopia
        $bottler = Supplier::query()->updateOrCreate(
            ['code' => 'EABSC'],
            [
                'name' => 'East Africa Bottling S.C.',
                'type' => Supplier::TYPE_BOTTLER,
                'contact' => 'Addis Ababa, Ethiopia',
                'terms' => 'Per bottler invoice agreement',
                'is_active' => true,
            ],
        );

        $plants = [
            ['code' => 'AA', 'name' => 'Addis Ababa Plant', 'location' => 'Addis Ababa'],
            ['code' => 'SEB', 'name' => 'Sebeta Plant', 'location' => 'Sebeta, Oromia'],
            ['code' => 'DD', 'name' => 'Dire Dawa Plant', 'location' => 'Dire Dawa'],
            ['code' => 'BDR', 'name' => 'Bahir Dar Plant', 'location' => 'Bahir Dar'],
        ];

        foreach ($plants as $plant) {
            SupplierPlant::query()->updateOrCreate(
                ['supplier_id' => $bottler->id, 'code' => $plant['code']],
                [
                    'name' => $plant['name'],
                    'location' => $plant['location'],
                    'is_active' => true,
                ],
            );
        }

        // 2. Partner Banks (Decision D11: bank-only electronic payments, no mobile money)
        $banks = [
            ['code' => 'CBO', 'name' => 'Commercial Bank of Oromia'],
            ['code' => 'AWASH', 'name' => 'Awash Bank'],
        ];

        foreach ($banks as $bank) {
            Bank::query()->updateOrCreate(
                ['code' => $bank['code']],
                [
                    'name' => $bank['name'],
                    'is_active' => true,
                ],
            );
        }

        // 3. Reason Codes
        $reasons = [
            // Stock-count reasons (A–G)
            [ReasonCode::TYPE_STOCK_COUNT, 'A', 'Counting error'],
            [ReasonCode::TYPE_STOCK_COUNT, 'B', 'Breakage'],
            [ReasonCode::TYPE_STOCK_COUNT, 'C', 'Receiving error'],
            [ReasonCode::TYPE_STOCK_COUNT, 'D', 'Picking or loading error'],
            [ReasonCode::TYPE_STOCK_COUNT, 'E', 'Expired'],
            [ReasonCode::TYPE_STOCK_COUNT, 'F', 'Unexplained or suspected theft'],
            [ReasonCode::TYPE_STOCK_COUNT, 'G', 'Other'],

            // Short-pick reasons (S, D, L, O)
            [ReasonCode::TYPE_SHORT_PICK, 'S', 'Stock-out'],
            [ReasonCode::TYPE_SHORT_PICK, 'D', 'Damaged'],
            [ReasonCode::TYPE_SHORT_PICK, 'L', 'Lost or missing'],
            [ReasonCode::TYPE_SHORT_PICK, 'O', 'Other'],

            // Adjustment reasons
            [ReasonCode::TYPE_ADJUSTMENT, 'COUNT_VAR', 'Stock count variance'],
            [ReasonCode::TYPE_ADJUSTMENT, 'BREAKAGE', 'Warehouse breakage'],
            [ReasonCode::TYPE_ADJUSTMENT, 'EXPIRY_WO', 'Expired stock write-off'],
            [ReasonCode::TYPE_ADJUSTMENT, 'RECLASS', 'Stock reclassification'],

            // Loss reasons
            [ReasonCode::TYPE_LOSS, 'TRANSIT_BREAK', 'Transit breakage'],
            [ReasonCode::TYPE_LOSS, 'THEFT', 'Suspected theft or pilferage'],
            [ReasonCode::TYPE_LOSS, 'SPILLAGE', 'Spillage or leakage'],
            [ReasonCode::TYPE_LOSS, 'OTHER_LOSS', 'Other loss'],
        ];

        foreach ($reasons as [$type, $code, $label]) {
            ReasonCode::query()->updateOrCreate(
                ['type' => $type, 'code' => $code],
                [
                    'label' => $label,
                    'is_active' => true,
                ],
            );
        }
    }
}
