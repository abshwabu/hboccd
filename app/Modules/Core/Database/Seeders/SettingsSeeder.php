<?php

namespace App\Modules\Core\Database\Seeders;

use App\Modules\Core\Services\SettingRegistry;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public static function registerBaselineDefinitions(): void
    {
        SettingRegistry::registerMany([
            // Tax rates
            [
                'key' => 'vat_rate',
                'group' => 'tax',
                'label' => 'VAT Rate (%)',
                'type' => 'decimal',
                'default' => '15',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => false,
            ],
            [
                'key' => 'withholding_rate',
                'group' => 'tax',
                'label' => 'Withholding Tax Rate (%)',
                'type' => 'decimal',
                'default' => '3',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => false,
            ],
            [
                'key' => 'excise_soft_drink',
                'group' => 'tax',
                'label' => 'Excise Rate — Soft Drinks (%)',
                'type' => 'decimal',
                'default' => '25',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => false,
            ],
            [
                'key' => 'excise_carbonated_water',
                'group' => 'tax',
                'label' => 'Excise Rate — Carbonated Mineral Water (%)',
                'type' => 'decimal',
                'default' => '10',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => false,
            ],

            // Warehouse & operations
            [
                'key' => 'grn_post_deadline_hours',
                'group' => 'warehouse',
                'label' => 'GRN Post Deadline (Hours)',
                'type' => 'integer',
                'default' => 4,
                'validation_rules' => ['required', 'integer', 'min:1'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'near_expiry_days',
                'group' => 'warehouse',
                'label' => 'Near-Expiry Alert Thresholds (Days)',
                'type' => 'array',
                'default' => [30, 15],
                'validation_rules' => ['required', 'array', 'min:1'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'returns_window_hours',
                'group' => 'warehouse',
                'label' => 'Customer Returns Window (Hours)',
                'type' => 'integer',
                'default' => 48,
                'validation_rules' => ['required', 'integer', 'min:1'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'empties_variance_pct',
                'group' => 'warehouse',
                'label' => 'Empties Variance Threshold (%)',
                'type' => 'decimal',
                'default' => '1',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'stock_count_accuracy_target',
                'group' => 'warehouse',
                'label' => 'Stock Count Accuracy Target (%)',
                'type' => 'decimal',
                'default' => '99',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'breakage_target_pct',
                'group' => 'warehouse',
                'label' => 'Breakage Target (%)',
                'type' => 'decimal',
                'default' => '0.5',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'fefo_target_pct',
                'group' => 'warehouse',
                'label' => 'FEFO Compliance Target (%)',
                'type' => 'decimal',
                'default' => '100',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:100'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'interbranch_transfers_enabled',
                'group' => 'warehouse',
                'label' => 'Inter-Branch Transfers Enabled',
                'type' => 'boolean',
                'default' => false,
                'validation_rules' => ['required', 'boolean'],
                'is_branch_scoped' => false,
            ],
            [
                'key' => 'damaged_empties_credit_mode',
                'group' => 'warehouse',
                'label' => 'Damaged Empties Credit Mode',
                'type' => 'string',
                'default' => 'none',
                'validation_rules' => ['required', 'in:none,partial,full'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'allow_unconfirmed_bank_release',
                'group' => 'sales',
                'label' => 'Allow Release on Unconfirmed Bank Payment (with Manager Exception)',
                'type' => 'boolean',
                'default' => false,
                'validation_rules' => ['required', 'boolean'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'demo_instant_dispatch',
                'group' => 'sales',
                'label' => 'Demo Instant Dispatch (Auto-Mark Picked & Verified)',
                'type' => 'boolean',
                'default' => false,
                'validation_rules' => ['required', 'boolean'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'uncollected_order_hours',
                'group' => 'sales',
                'label' => 'Paid-But-Uncollected Order Alert Limit (Hours)',
                'type' => 'integer',
                'default' => 24,
                'validation_rules' => ['required', 'integer', 'min:1'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'empties_expected_ratio',
                'group' => 'van',
                'label' => 'Van Empties Expected Return Ratio (Informational)',
                'type' => 'decimal',
                'default' => '1.0',
                'validation_rules' => ['required', 'numeric', 'min:0', 'max:2'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'van_shortage_policy',
                'group' => 'van',
                'label' => 'Van Settlement Shortage Policy',
                'type' => 'string',
                'default' => 'recover_from_salesman',
                'validation_rules' => ['required', 'in:recover_from_salesman,write_off_manager_approval,split'],
                'is_branch_scoped' => true,
            ],

            // Security
            [
                'key' => 'session_timeout_minutes',
                'group' => 'security',
                'label' => 'Session Idle Timeout (Minutes)',
                'type' => 'integer',
                'default' => 120,
                'validation_rules' => ['required', 'integer', 'min:5', 'max:1440'],
                'is_branch_scoped' => false,
            ],
            [
                'key' => 'reversal_requires_supervisor_approval',
                'group' => 'security',
                'label' => 'Require Supervisor Approval for Reversals',
                'type' => 'boolean',
                'default' => false,
                'validation_rules' => ['required', 'boolean'],
                'is_branch_scoped' => true,
            ],

            // Approval & operational limits (null = must be configured before go-live)
            [
                'key' => 'large_order_value',
                'group' => 'limits',
                'label' => 'Large Order Approval Threshold (ETB)',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'adjustment_gm_limit',
                'group' => 'limits',
                'label' => 'Stock Adjustment GM Approval Limit (ETB)',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'van_daily_expense_cap',
                'group' => 'limits',
                'label' => 'Van Daily Expense Cap (ETB)',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'van_cash_limit',
                'group' => 'limits',
                'label' => 'Van Cash Holding Limit (ETB)',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],

            // Tolerances (null = must be configured before go-live)
            [
                'key' => 'tolerance_receiving',
                'group' => 'tolerances',
                'label' => 'Receiving Variance Tolerance',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'tolerance_count',
                'group' => 'tolerances',
                'label' => 'Stock Count Variance Tolerance',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'tolerance_van_stock',
                'group' => 'tolerances',
                'label' => 'Van Stock Variance Tolerance',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'tolerance_van_cash',
                'group' => 'tolerances',
                'label' => 'Van Cash Variance Tolerance (ETB)',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'tolerance_empties',
                'group' => 'tolerances',
                'label' => 'Empties Variance Tolerance',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'tolerance_price_difference',
                'group' => 'tolerances',
                'label' => 'Invoice Price Difference Tolerance (ETB)',
                'type' => 'decimal',
                'default' => null,
                'validation_rules' => ['nullable', 'numeric', 'min:0'],
                'is_branch_scoped' => true,
            ],
            [
                'key' => 'fleet_expiry_enforcement',
                'group' => 'operations',
                'label' => 'Fleet Insurance/Inspection Expiry Enforcement',
                'type' => 'string',
                'default' => 'block',
                'validation_rules' => ['required', 'string', 'in:block,warn'],
                'is_branch_scoped' => true,
            ],
        ]);
    }

    public function run(): void
    {
        self::registerBaselineDefinitions();
        SettingRegistry::sync();
    }
}
