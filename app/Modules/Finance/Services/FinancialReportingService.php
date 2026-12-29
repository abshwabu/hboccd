<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\MonthEndClose;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class FinancialReportingService implements FinancialReportingServiceContract
{
    public function __construct(
        private readonly JournalServiceContract $journals,
    ) {}

    public function trialBalance(?int $branchId, string $asOfDate): array
    {
        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journals.date', '<=', $asOfDate)
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->selectRaw('accounts.code, accounts.name, accounts.type, SUM(journal_lines.debit) as total_debit, SUM(journal_lines.credit) as total_credit');

        if ($branchId !== null) {
            $query->where('journal_lines.branch_id', $branchId);
        }

        $rows = $query->get();

        $totalDr = BigDecimal::of('0.00');
        $totalCr = BigDecimal::of('0.00');
        $accounts = [];

        foreach ($rows as $r) {
            $dr = Rounding::money((string) ($r->total_debit ?: '0'));
            $cr = Rounding::money((string) ($r->total_credit ?: '0'));
            $totalDr = $totalDr->plus($dr);
            $totalCr = $totalCr->plus($cr);

            $accounts[] = [
                'code' => (string) $r->code,
                'name' => (string) $r->name,
                'type' => (string) $r->type,
                'debit' => (string) $dr,
                'credit' => (string) $cr,
            ];
        }

        $totalDr = Rounding::money($totalDr);
        $totalCr = Rounding::money($totalCr);

        return [
            'branch_id' => $branchId,
            'as_of' => $asOfDate,
            'total_debit' => (string) $totalDr,
            'total_credit' => (string) $totalCr,
            'balanced' => $totalDr->compareTo($totalCr) === 0,
            'accounts' => $accounts,
        ];
    }

    public function incomeStatement(?int $branchId, string $fromDate, string $toDate): array
    {
        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereBetween('journals.date', [$fromDate, $toDate])
            ->whereIn('accounts.type', [Account::TYPE_INCOME, Account::TYPE_EXPENSE])
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->selectRaw('accounts.code, accounts.name, accounts.type, SUM(journal_lines.debit) as total_debit, SUM(journal_lines.credit) as total_credit');

        if ($branchId !== null) {
            $query->where('journal_lines.branch_id', $branchId);
        }

        $rows = $query->get();
        $totalIncome = BigDecimal::of('0.00');
        $totalExpenses = BigDecimal::of('0.00');
        $income = [];
        $expenses = [];

        foreach ($rows as $r) {
            $dr = Rounding::money((string) ($r->total_debit ?: '0'));
            $cr = Rounding::money((string) ($r->total_credit ?: '0'));

            if ($r->type === Account::TYPE_INCOME) {
                $amt = Rounding::money($cr->minus($dr));
                $totalIncome = $totalIncome->plus($amt);
                $income[] = ['code' => (string) $r->code, 'name' => (string) $r->name, 'amount' => (string) $amt];
            } else {
                $amt = Rounding::money($dr->minus($cr));
                $totalExpenses = $totalExpenses->plus($amt);
                $expenses[] = ['code' => (string) $r->code, 'name' => (string) $r->name, 'amount' => (string) $amt];
            }
        }

        $totalIncome = Rounding::money($totalIncome);
        $totalExpenses = Rounding::money($totalExpenses);
        $netProfit = Rounding::money($totalIncome->minus($totalExpenses));

        return [
            'branch_id' => $branchId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'total_income' => (string) $totalIncome,
            'total_expenses' => (string) $totalExpenses,
            'net_profit' => (string) $netProfit,
            'income' => $income,
            'expenses' => $expenses,
        ];
    }

    public function balanceSheet(?int $branchId, string $asOfDate): array
    {
        $tb = $this->trialBalance($branchId, $asOfDate);

        $assets = BigDecimal::of('0.00');
        $liabilities = BigDecimal::of('0.00');
        $equity = BigDecimal::of('0.00');
        $income = BigDecimal::of('0.00');
        $expenses = BigDecimal::of('0.00');

        $assetAccounts = [];
        $liabilityAccounts = [];
        $equityAccounts = [];

        foreach ($tb['accounts'] as $acct) {
            $dr = BigDecimal::of($acct['debit']);
            $cr = BigDecimal::of($acct['credit']);

            if ($acct['type'] === Account::TYPE_ASSET) {
                $amt = Rounding::money($dr->minus($cr));
                $assets = $assets->plus($amt);
                $assetAccounts[] = ['code' => $acct['code'], 'name' => $acct['name'], 'amount' => (string) $amt];
            } elseif ($acct['type'] === Account::TYPE_LIABILITY) {
                $amt = Rounding::money($cr->minus($dr));
                $liabilities = $liabilities->plus($amt);
                $liabilityAccounts[] = ['code' => $acct['code'], 'name' => $acct['name'], 'amount' => (string) $amt];
            } elseif ($acct['type'] === Account::TYPE_EQUITY) {
                $amt = Rounding::money($cr->minus($dr));
                $equity = $equity->plus($amt);
                $equityAccounts[] = ['code' => $acct['code'], 'name' => $acct['name'], 'amount' => (string) $amt];
            } elseif ($acct['type'] === Account::TYPE_INCOME) {
                $income = $income->plus($cr->minus($dr));
            } elseif ($acct['type'] === Account::TYPE_EXPENSE) {
                $expenses = $expenses->plus($dr->minus($cr));
            }
        }

        $assets = Rounding::money($assets);
        $liabilities = Rounding::money($liabilities);
        $equity = Rounding::money($equity);
        $currentEarnings = Rounding::money($income->minus($expenses));
        $liabilitiesAndEquity = Rounding::money($liabilities->plus($equity)->plus($currentEarnings));

        return [
            'branch_id' => $branchId,
            'as_of' => $asOfDate,
            'total_assets' => (string) $assets,
            'total_liabilities' => (string) $liabilities,
            'total_equity' => (string) $equity,
            'current_earnings' => (string) $currentEarnings,
            'liabilities_and_equity' => (string) $liabilitiesAndEquity,
            'balanced' => $assets->compareTo($liabilitiesAndEquity) === 0,
            'assets' => $assetAccounts,
            'liabilities' => $liabilityAccounts,
            'equity' => $equityAccounts,
        ];
    }

    public function cashFlowSummary(?int $branchId, string $fromDate, string $toDate): array
    {
        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereBetween('journals.date', [$fromDate, $toDate])
            ->where(static function ($q): void {
                $q->where('accounts.code', '1010')
                    ->orWhere('accounts.code', 'like', '102%');
            });

        if ($branchId !== null) {
            $query->where('journal_lines.branch_id', $branchId);
        }

        $inflows = Rounding::money((string) ($query->clone()->sum('journal_lines.debit') ?: '0'));
        $outflows = Rounding::money((string) ($query->clone()->sum('journal_lines.credit') ?: '0'));

        return [
            'branch_id' => $branchId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'inflows' => (string) $inflows,
            'outflows' => (string) $outflows,
            'net_cash_flow' => (string) Rounding::money($inflows->minus($outflows)),
        ];
    }

    public function taxReports(?int $branchId, string $fromDate, string $toDate): array
    {
        $outputVat = $this->netAccountMovement($branchId, '2100', $fromDate, $toDate, creditNormal: true);
        $inputVat = $this->netAccountMovement($branchId, '1300', $fromDate, $toDate, creditNormal: false);
        $wht = $this->netAccountMovement($branchId, '2110', $fromDate, $toDate, creditNormal: true);
        $exciseLedger = $this->netAccountMovement($branchId, '5020', $fromDate, $toDate, creditNormal: false);

        $invQuery = DB::table('supplier_invoices')
            ->whereBetween('invoice_date', [$fromDate, $toDate])
            ->whereIn('status', ['posted', 'matched', 'approved', 'paid']);
        if ($branchId !== null) {
            $invQuery->where('branch_id', $branchId);
        }
        $exciseB = BigDecimal::of((string) ($invQuery->clone()->sum('total_b') ?: '0'));
        $exciseC = BigDecimal::of((string) ($invQuery->clone()->sum('total_c') ?: '0'));
        $exciseTotal = Rounding::money($exciseLedger->plus($exciseB)->plus($exciseC));

        return [
            'branch_id' => $branchId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'output_vat' => (string) $outputVat,
            'input_vat' => (string) $inputVat,
            'net_vat_payable' => (string) Rounding::money($outputVat->minus($inputVat)),
            'withholding_payable' => (string) $wht,
            'excise_cost' => (string) $exciseTotal,
        ];
    }

    public function completeMonthEndClose(
        FiscalPeriod $period,
        ?int $branchId,
        array $checklist,
        User $actor,
        ?string $notes = null,
    ): MonthEndClose {
        foreach (MonthEndClose::REQUIRED_ITEMS as $item) {
            if (empty($checklist[$item])) {
                throw new DomainException("Month-end close requires [{$item}] to be reconciled and ticked before locking period {$period->name}.");
            }
        }

        return DB::transaction(function () use ($period, $branchId, $checklist, $actor, $notes): MonthEndClose {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            /** @var MonthEndClose $close */
            $close = MonthEndClose::query()->updateOrCreate(
                ['branch_id' => $branchId, 'fiscal_period_id' => $period->id],
                [
                    'checklist' => $checklist,
                    'status' => MonthEndClose::STATUS_SIGNED_OFF,
                    'signed_off_by' => $actor->id,
                    'signed_off_at' => $now,
                    'notes' => $notes,
                ],
            );

            $this->journals->lockPeriod($period, $actor);

            return $close->refresh();
        });
    }

    private function netAccountMovement(?int $branchId, string $code, string $fromDate, string $toDate, bool $creditNormal): BigDecimal
    {
        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('accounts.code', $code)
            ->whereBetween('journals.date', [$fromDate, $toDate]);

        if ($branchId !== null) {
            $query->where('journal_lines.branch_id', $branchId);
        }

        $dr = BigDecimal::of((string) ($query->clone()->sum('journal_lines.debit') ?: '0'));
        $cr = BigDecimal::of((string) ($query->clone()->sum('journal_lines.credit') ?: '0'));

        return Rounding::money($creditNormal ? $cr->minus($dr) : $dr->minus($cr));
    }
}
