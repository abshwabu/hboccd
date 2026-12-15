<?php

namespace App\Modules\Finance\Contracts;

use App\Models\User;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\MonthEndClose;

interface FinancialReportingServiceContract
{
    /**
     * Trial balance per branch ($branchId != null) or consolidated ($branchId == null).
     *
     * @return array{
     *     branch_id: ?int,
     *     as_of: string,
     *     total_debit: string,
     *     total_credit: string,
     *     balanced: bool,
     *     accounts: list<array{code: string, name: string, type: string, debit: string, credit: string}>,
     * }
     */
    public function trialBalance(?int $branchId, string $asOfDate): array;

    /**
     * Income statement (P&L) per branch or consolidated.
     *
     * @return array{
     *     branch_id: ?int,
     *     from_date: string,
     *     to_date: string,
     *     total_income: string,
     *     total_expenses: string,
     *     net_profit: string,
     *     income: list<array{code: string, name: string, amount: string}>,
     *     expenses: list<array{code: string, name: string, amount: string}>,
     * }
     */
    public function incomeStatement(?int $branchId, string $fromDate, string $toDate): array;

    /**
     * Balance sheet per branch or consolidated (Assets = Liabilities + Equity + Current Earnings).
     *
     * @return array{
     *     branch_id: ?int,
     *     as_of: string,
     *     total_assets: string,
     *     total_liabilities: string,
     *     total_equity: string,
     *     current_earnings: string,
     *     liabilities_and_equity: string,
     *     balanced: bool,
     * }
     */
    public function balanceSheet(?int $branchId, string $asOfDate): array;

    /**
     * Cash flow summary (net movement in cash & bank accounts).
     *
     * @return array{branch_id: ?int, from_date: string, to_date: string, inflows: string, outflows: string, net_cash_flow: string}
     */
    public function cashFlowSummary(?int $branchId, string $fromDate, string $toDate): array;

    /**
     * Ethiopian tax reports (reports only, no filing): VAT output/input, withholding payable, excise cost.
     *
     * @return array{
     *     branch_id: ?int,
     *     from_date: string,
     *     to_date: string,
     *     output_vat: string,
     *     input_vat: string,
     *     net_vat_payable: string,
     *     withholding_payable: string,
     *     excise_cost: string,
     * }
     */
    public function taxReports(?int $branchId, string $fromDate, string $toDate): array;

    /**
     * Sign off month-end close checklist (requires all 4 reconciliations true) and lock the fiscal period.
     *
     * @param  array<string, bool>  $checklist
     */
    public function completeMonthEndClose(
        FiscalPeriod $period,
        ?int $branchId,
        array $checklist,
        User $actor,
        ?string $notes = null,
    ): MonthEndClose;
}
