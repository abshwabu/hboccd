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
            [
                'code' => 'day_closing',
                'name' => 'Daily Depot Sales Closing Checklist',
                'description' => 'End-of-day reconciliation of cash, bank receipts, stock issued, empties, gate passes, uncollected orders, and voids.',
                'items' => [
                    ['key' => 'cash_and_bank_reconciled', 'label' => 'Cash and bank receipts reconciled against system totals', 'mandatory' => true],
                    ['key' => 'stock_issued_matches_docs', 'label' => 'Stock issued matches delivery notes and gate passes', 'mandatory' => true],
                    ['key' => 'empties_counted_matches_records', 'label' => 'Empties counted at bay match recorded empties receipts', 'mandatory' => true],
                    ['key' => 'gate_log_matches_passes', 'label' => 'Security gate log reconciled against issued gate passes', 'mandatory' => true],
                    ['key' => 'uncollected_orders_listed', 'label' => 'Paid-but-uncollected orders reviewed and listed', 'mandatory' => true],
                    ['key' => 'voids_reviewed', 'label' => 'All voids and reversals reviewed by supervisor', 'mandatory' => true],
                ],
                'is_active' => true,
            ],
            [
                'code' => 'dispatch_loadout',
                'name' => 'Dispatch Sheet Load-Out Checklist',
                'description' => 'Mandatory load-out verification before vehicle release and gate-out.',
                'items' => [
                    ['key' => 'last_drop_first', 'label' => 'Multi-drop vehicle loaded last drop first', 'mandatory' => true],
                    ['key' => 'load_equals_pick_list', 'label' => 'Physical load count matches verified pick list', 'mandatory' => true],
                    ['key' => 'seal_applied', 'label' => 'Security seal applied and seal number recorded', 'mandatory' => true],
                    ['key' => 'vehicle_clean_tarp_secure', 'label' => 'Vehicle clean and tarp/straps secure', 'mandatory' => true],
                    ['key' => 'gate_pass_issued', 'label' => 'Gate pass issued and handed to driver/collector', 'mandatory' => true],
                ],
                'is_active' => true,
            ],
            [
                'code' => 'pre_trip_inspection',
                'name' => 'Pre-Trip Vehicle Inspection Gate',
                'description' => 'Mandatory vehicle safety and cleanliness inspection prior to gate-out release.',
                'items' => [
                    ['key' => 'tyres', 'label' => 'Tyres inflated, good tread, and lug nuts secure', 'mandatory' => true],
                    ['key' => 'lights', 'label' => 'Headlights, brake lights, and indicators working', 'mandatory' => true],
                    ['key' => 'brakes', 'label' => 'Service and parking brakes tested and operational', 'mandatory' => true],
                    ['key' => 'tarp', 'label' => 'Tarpaulin / side curtains intact and securely fastened', 'mandatory' => true],
                    ['key' => 'fuel', 'label' => 'Fuel level sufficient for planned route', 'mandatory' => true],
                    ['key' => 'cleanliness', 'label' => 'Cargo deck clean, dry, and free of contamination', 'mandatory' => true],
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
