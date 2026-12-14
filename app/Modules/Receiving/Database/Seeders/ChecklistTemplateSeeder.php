<?php

namespace App\Modules\Receiving\Database\Seeders;

use App\Modules\Receiving\Models\ChecklistTemplate;
use Illuminate\Database\Seeder;

class ChecklistTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'code' => ChecklistTemplate::CODE_GATE_PRE_OFFLOAD,
                'name' => 'Gate Pre-Offload Checklist',
                'description' => 'Mandatory security and safety verification before a bottler truck may begin offloading at the receiving bay.',
                'items' => [
                    ['key' => 'seals_intact', 'label' => 'Seals intact and numbers match dispatch documents', 'mandatory' => true],
                    ['key' => 'documents_match', 'label' => 'Delivery note, invoice, and PO / load number match', 'mandatory' => true],
                    ['key' => 'vehicle_clean', 'label' => 'Vehicle clean, dry, and free of contamination or leaks', 'mandatory' => true],
                    ['key' => 'ppe_worn', 'label' => 'Offloading crew wearing required PPE (safety boots, high-vis, gloves)', 'mandatory' => true],
                    ['key' => 'forklift_operator_licensed', 'label' => 'Forklift operator licensed and pre-shift check passed', 'mandatory' => true],
                    ['key' => 'area_clear', 'label' => 'Receiving bay / offload area clear and safe', 'mandatory' => true],
                ],
                'is_active' => true,
            ],
            [
                'code' => ChecklistTemplate::CODE_PRE_GRN_SIGN,
                'name' => 'Pre-GRN-Sign Checklist',
                'description' => 'Mandatory verification completed before signing off and posting a Goods Receipt Note (GRN).',
                'items' => [
                    ['key' => 'seals_intact', 'label' => 'Seals intact verified and recorded on gate log', 'mandatory' => true],
                    ['key' => 'documents_match', 'label' => 'Blind count reconciled against bottler delivery note and PO', 'mandatory' => true],
                    ['key' => 'vehicle_clean', 'label' => 'Vehicle cleanliness and cargo condition inspected', 'mandatory' => true],
                    ['key' => 'ppe_worn', 'label' => 'PPE worn by all receiving and warehouse personnel', 'mandatory' => true],
                    ['key' => 'forklift_operator_licensed', 'label' => 'Forklift operator licensed and handling safe', 'mandatory' => true],
                    ['key' => 'area_clear', 'label' => 'Receiving and staging area clear before sign-off', 'mandatory' => true],
                    ['key' => 'batches_and_expiry_recorded', 'label' => 'Batch codes and expiry dates captured for all received lines', 'mandatory' => true],
                    ['key' => 'discrepancies_logged', 'label' => 'Any shortages, breakages, or quality holds logged with evidence', 'mandatory' => true],
                ],
                'is_active' => true,
            ],
            [
                'code' => 'daily_housekeeping',
                'name' => 'Daily Warehouse Housekeeping Checklist',
                'description' => 'Daily warehouse hygiene, storage condition, leak, and pest control check signed by the warehouse supervisor.',
                'items' => [
                    ['key' => 'cleanliness', 'label' => 'Aisles, floors, and racks clean and free of debris', 'mandatory' => true],
                    ['key' => 'temperature_and_ventilation', 'label' => 'Storage temperature and ventilation within acceptable range', 'mandatory' => true],
                    ['key' => 'leaks', 'label' => 'No roof, pipe, or product leaks detected', 'mandatory' => true],
                    ['key' => 'pests', 'label' => 'No evidence of pests; traps and doors secure', 'mandatory' => true],
                ],
                'is_active' => true,
            ],
        ];

        foreach ($templates as $template) {
            ChecklistTemplate::query()->updateOrCreate(
                ['code' => $template['code']],
                $template,
            );
        }
    }
}
