<?php

namespace App\Modules\Migration\Services;

use App\Models\User;
use App\Modules\Migration\Contracts\CutoverServiceContract;
use App\Modules\Migration\Models\CutoverSignoff;
use App\Modules\Migration\Models\DowntimeEntry;
use App\Modules\Migration\Models\ParallelRunReconciliation;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CutoverService implements CutoverServiceContract
{
    public function freeze(int $branchId, string $cutoverDate, ?User $actor = null): CutoverSignoff
    {
        /** @var CutoverSignoff $signoff */
        $signoff = CutoverSignoff::withoutGlobalScopes()->updateOrCreate(
            ['branch_id' => $branchId, 'cutover_date' => $cutoverDate],
            [
                'status' => CutoverSignoff::STATUS_FROZEN,
                'frozen_at' => now(),
            ],
        );

        return $signoff;
    }

    public function isFrozen(int $branchId): bool
    {
        return CutoverSignoff::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('status', CutoverSignoff::STATUS_FROZEN)
            ->exists();
    }

    public function signOff(CutoverSignoff $signoff, string $role, User $signer): CutoverSignoff
    {
        $columnMap = [
            'gm' => ['user' => 'gm_user_id', 'at' => 'gm_signed_at'],
            'finance' => ['user' => 'finance_user_id', 'at' => 'finance_signed_at'],
            'warehouse' => ['user' => 'warehouse_user_id', 'at' => 'warehouse_signed_at'],
            'sales' => ['user' => 'sales_user_id', 'at' => 'sales_signed_at'],
        ];

        if (! isset($columnMap[$role])) {
            throw new InvalidArgumentException("Invalid cut-over sign-off role [{$role}]. Expected gm, finance, warehouse, or sales.");
        }

        // 4-way SoD: four different users must sign off
        foreach ($columnMap as $otherRole => $cols) {
            if ($otherRole === $role) {
                continue;
            }
            $otherUserId = $signoff->getAttribute($cols['user']);
            if (is_numeric($otherUserId) && (int) $otherUserId === $signer->id) {
                throw new DomainException("Separation of duties violation: user #{$signer->id} already signed off as [{$otherRole}] and cannot also sign as [{$role}].");
            }
        }

        $signoff->setAttribute($columnMap[$role]['user'], $signer->id);
        $signoff->setAttribute($columnMap[$role]['at'], now());

        $allFourSigned = $signoff->gm_user_id !== null
            && $signoff->finance_user_id !== null
            && $signoff->warehouse_user_id !== null
            && $signoff->sales_user_id !== null;

        if ($allFourSigned) {
            $signoff->status = CutoverSignoff::STATUS_SIGNED_OFF;
        }

        $signoff->save();

        return $signoff->refresh();
    }

    public function open(CutoverSignoff $signoff, ?User $actor = null): CutoverSignoff
    {
        if ($signoff->status !== CutoverSignoff::STATUS_SIGNED_OFF) {
            throw new DomainException('Cannot open branch for live operations until all four cut-over sign-offs (GM, Finance, Warehouse, Sales) are complete.');
        }

        $signoff->update([
            'status' => CutoverSignoff::STATUS_LIVE,
            'opened_at' => now(),
        ]);

        return $signoff->refresh();
    }

    public function recordDowntimeEntry(
        int $branchId,
        string $documentType,
        string $originalNumber,
        string $originalDate,
        string $reason,
        User $actor,
        ?CarbonInterface $enteredAt = null,
    ): DowntimeEntry {
        $entered = $enteredAt !== null ? CarbonImmutable::instance($enteredAt) : CarbonImmutable::now();
        $origEndOfDay = CarbonImmutable::parse($originalDate)->endOfDay();
        $within24h = $entered->lessThanOrEqualTo($origEndOfDay->addHours(24));

        /** @var DowntimeEntry $entry */
        $entry = DowntimeEntry::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'document_type' => $documentType,
            'original_number' => $originalNumber,
            'original_date' => $originalDate,
            'entered_at' => $entered,
            'within_24h' => $within24h,
            'reason' => $reason,
            'entered_by' => $actor->id,
        ]);

        return $entry;
    }

    public function recordParallelRunComparison(
        int $branchId,
        string $runDate,
        int $paperStockCases,
        string $paperCashEtb,
        int $paperEmptiesCases,
        User $supervisor,
        ?string $notes = null,
    ): ParallelRunReconciliation {
        // System stock in cases
        $stockRows = DB::table('stock_balances')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.status', 'available')
            ->select('stock_balances.quantity_units', 'products.units_per_case')
            ->get();

        $systemStockCases = 0;
        foreach ($stockRows as $r) {
            $upc = max(1, (int) $r->units_per_case);
            $systemStockCases += (int) intdiv((int) $r->quantity_units, $upc);
        }

        // System cash balance (account 1010 net debit up to runDate)
        $cashRow = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journals.branch_id', $branchId)
            ->where('journals.status', 'posted')
            ->where('journals.date', '<=', $runDate)
            ->where('accounts.code', '1010')
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as dr, COALESCE(SUM(journal_lines.credit), 0) as cr')
            ->first();
        $systemCash = Rounding::money(BigDecimal::of((string) ($cashRow->dr ?? '0'))->minus(BigDecimal::of((string) ($cashRow->cr ?? '0'))));

        // System empties cases
        $systemEmptiesCases = (int) DB::table('empties_ledger')
            ->where('branch_id', $branchId)
            ->sum('qty_delta');

        $paperCash = Rounding::money($paperCashEtb);
        $stockDiff = $paperStockCases - $systemStockCases;
        $cashDiff = Rounding::money($paperCash->minus($systemCash));
        $emptiesDiff = $paperEmptiesCases - $systemEmptiesCases;
        $isMatched = $stockDiff === 0 && $cashDiff->compareTo(BigDecimal::zero()) === 0 && $emptiesDiff === 0;

        /** @var ParallelRunReconciliation $rec */
        $rec = ParallelRunReconciliation::withoutGlobalScopes()->updateOrCreate(
            ['branch_id' => $branchId, 'run_date' => $runDate],
            [
                'paper_stock_cases' => $paperStockCases,
                'system_stock_cases' => $systemStockCases,
                'stock_diff_cases' => $stockDiff,
                'paper_cash_etb' => (string) $paperCash,
                'system_cash_etb' => (string) $systemCash,
                'cash_diff_etb' => (string) $cashDiff,
                'paper_empties_cases' => $paperEmptiesCases,
                'system_empties_cases' => $systemEmptiesCases,
                'empties_diff_cases' => $emptiesDiff,
                'is_matched' => $isMatched,
                'recorded_by' => $supervisor->id,
                'notes' => $notes,
            ],
        );

        return $rec;
    }
}
