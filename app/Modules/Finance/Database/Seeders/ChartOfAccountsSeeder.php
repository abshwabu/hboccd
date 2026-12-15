<?php

namespace App\Modules\Finance\Database\Seeders;

use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\CostCentre;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChartOfAccountsSeeder extends Seeder
{
    /**
     * Standard Ethiopian beverage trading-company chart of accounts.
     *
     * @var list<array{code: string, name: string, type: string, is_postable: bool, parent?: string}>
     */
    public const array DEFAULT_ACCOUNTS = [
        // Assets
        ['code' => '1010', 'name' => 'Cash on Hand', 'type' => Account::TYPE_ASSET, 'is_postable' => true],
        ['code' => '1020', 'name' => 'Bank Accounts', 'type' => Account::TYPE_ASSET, 'is_postable' => false],
        ['code' => '1021', 'name' => 'Bank — General Collection Account', 'type' => Account::TYPE_ASSET, 'is_postable' => true, 'parent' => '1020'],
        ['code' => '1030', 'name' => 'Van Cash Shortage Receivable', 'type' => Account::TYPE_ASSET, 'is_postable' => true],
        ['code' => '1100', 'name' => 'Accounts Receivable — Customers', 'type' => Account::TYPE_ASSET, 'is_postable' => true],
        ['code' => '1200', 'name' => 'Inventory — Full Goods', 'type' => Account::TYPE_ASSET, 'is_postable' => true],
        ['code' => '1210', 'name' => 'Inventory — Empties at Deposit Value', 'type' => Account::TYPE_ASSET, 'is_postable' => true],
        ['code' => '1300', 'name' => 'Input VAT Receivable', 'type' => Account::TYPE_ASSET, 'is_postable' => true],
        ['code' => '1500', 'name' => 'Fixed Assets', 'type' => Account::TYPE_ASSET, 'is_postable' => false],
        ['code' => '1510', 'name' => 'Vehicles & Fleet', 'type' => Account::TYPE_ASSET, 'is_postable' => true, 'parent' => '1500'],
        ['code' => '1520', 'name' => 'Warehouse Equipment', 'type' => Account::TYPE_ASSET, 'is_postable' => true, 'parent' => '1500'],
        ['code' => '1590', 'name' => 'Accumulated Depreciation', 'type' => Account::TYPE_ASSET, 'is_postable' => true, 'parent' => '1500'],

        // Liabilities
        ['code' => '2010', 'name' => 'Accounts Payable — Bottler', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],
        ['code' => '2020', 'name' => 'Goods Received Not Invoiced (GRNI)', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],
        ['code' => '2100', 'name' => 'Output VAT Payable', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],
        ['code' => '2110', 'name' => 'Withholding Tax Payable', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],
        ['code' => '2200', 'name' => 'Customer Deposits for Empties', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],
        ['code' => '2210', 'name' => 'Prepaid Customers', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],
        ['code' => '2300', 'name' => 'Payroll Liabilities', 'type' => Account::TYPE_LIABILITY, 'is_postable' => true],

        // Equity
        ['code' => '3010', 'name' => 'Owner Capital', 'type' => Account::TYPE_EQUITY, 'is_postable' => true],
        ['code' => '3020', 'name' => 'Retained Earnings', 'type' => Account::TYPE_EQUITY, 'is_postable' => true],

        // Income
        ['code' => '4010', 'name' => 'Sales — Full Goods', 'type' => Account::TYPE_INCOME, 'is_postable' => true],
        ['code' => '4020', 'name' => 'Other Income', 'type' => Account::TYPE_INCOME, 'is_postable' => true],

        // Expenses
        ['code' => '5010', 'name' => 'Cost of Goods Sold', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '5020', 'name' => 'Excise Included in Cost', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6010', 'name' => 'Fuel & Fleet Expenses', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6020', 'name' => 'Warehouse & Handling Expenses', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6030', 'name' => 'Route & Van Expenses', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6040', 'name' => 'Payroll Expense', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6050', 'name' => 'Depreciation Expense', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6060', 'name' => 'Breakage, Spoilage & Write-Offs', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
        ['code' => '6070', 'name' => 'General & Administrative Expenses', 'type' => Account::TYPE_EXPENSE, 'is_postable' => true],
    ];

    public function run(): void
    {
        $byCode = [];
        foreach (self::DEFAULT_ACCOUNTS as $def) {
            $parentId = isset($def['parent'], $byCode[$def['parent']]) ? $byCode[$def['parent']] : null;

            /** @var Account $account */
            $account = Account::query()->firstOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'type' => $def['type'],
                    'parent_id' => $parentId,
                    'is_postable' => $def['is_postable'],
                    'is_active' => true,
                ],
            );
            $byCode[$def['code']] = $account->id;
        }

        // One postable bank account child per configured bank_accounts row
        $bankParentId = $byCode['1020'] ?? null;
        $bankAccounts = DB::table('bank_accounts')->orderBy('id')->get(['id', 'account_name', 'account_no']);
        foreach ($bankAccounts as $ba) {
            $code = '1020-B'.(int) $ba->id;
            Account::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => "Bank — {$ba->account_name} ({$ba->account_no})",
                    'type' => Account::TYPE_ASSET,
                    'parent_id' => $bankParentId,
                    'bank_account_id' => (int) $ba->id,
                    'is_postable' => true,
                    'is_active' => true,
                ],
            );
        }

        // Cost centres per branch (depot, van, delivery, admin)
        $branches = DB::table('branches')->get(['id', 'code', 'name']);
        foreach ($branches as $branch) {
            foreach (CostCentre::CHANNELS as $channel) {
                $ccCode = strtoupper((string) $branch->code.'-'.$channel);
                CostCentre::withoutGlobalScopes()->firstOrCreate(
                    ['branch_id' => (int) $branch->id, 'channel' => $channel],
                    [
                        'code' => $ccCode,
                        'name' => "{$branch->name} — ".ucfirst($channel),
                        'is_active' => true,
                    ],
                );
            }
        }

        // Default fiscal year 2026 with 12 open monthly periods
        /** @var FiscalYear $fy */
        $fy = FiscalYear::query()->firstOrCreate(
            ['name' => 'FY 2026'],
            [
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'status' => FiscalYear::STATUS_OPEN,
            ],
        );

        for ($month = 1; $month <= 12; $month++) {
            $start = CarbonImmutable::create(2026, $month, 1);
            $end = $start->endOfMonth();
            FiscalPeriod::query()->firstOrCreate(
                ['fiscal_year_id' => $fy->id, 'period_no' => $month],
                [
                    'name' => $start->format('M Y'),
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'status' => FiscalPeriod::STATUS_OPEN,
                ],
            );
        }
    }
}
