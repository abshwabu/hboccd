<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\DTOs\ImportRowIssue;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningTrialBalanceImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.trial_balance';
    }

    public function label(): string
    {
        return 'Opening Balances — Trial Balance Journal';
    }

    protected function category(): string
    {
        return 'trial_balance';
    }

    protected function amountColumn(): string
    {
        return 'debit';
    }

    public function headers(): array
    {
        return ['cutover_date', 'account_code', 'debit', 'credit', 'memo'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'account_code' => '1010',
            'debit' => '100000.00',
            'credit' => '0.00',
            'memo' => 'Opening TB',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'account_code' => ['required', 'string', 'max:32'],
            'debit' => ['required', 'numeric', 'min:0'],
            'credit' => ['required', 'numeric', 'min:0'],
            'memo' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['cutover_date'] ?? ''))).'|'.strtoupper(trim((string) ($row['account_code'] ?? '')));
    }

    public function dataQualityChecks(array $row, ImportContext $context, array $allRows = []): array
    {
        if ($allRows === [] || $row !== $allRows[0]) {
            return [];
        }

        $totalDr = BigDecimal::of('0.00');
        $totalCr = BigDecimal::of('0.00');
        foreach ($allRows as $r) {
            $totalDr = $totalDr->plus(Rounding::money((string) ($r['debit'] ?? '0.00')));
            $totalCr = $totalCr->plus(Rounding::money((string) ($r['credit'] ?? '0.00')));
        }

        if ($totalDr->compareTo($totalCr) !== 0) {
            return [
                new ImportRowIssue(
                    severity: ImportRowIssue::SEVERITY_ERROR,
                    column: 'debit',
                    message: "Opening trial balance is out of balance: total debits ({$totalDr}) != total credits ({$totalCr}).",
                ),
            ];
        }

        return [];
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $branchId = (int) $context->branchId;
        $acctId = DB::table('accounts')->where('code', trim((string) $row['account_code']))->value('id');
        if (! is_numeric($acctId)) {
            throw new DomainException("Account [{$row['account_code']}] not found.");
        }

        $debit = (string) Rounding::money((string) $row['debit']);
        $credit = (string) Rounding::money((string) $row['credit']);
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $debit,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $acctId, $debit, $credit, $cutoverDate, $row, $context): void {
                // Group all opening TB lines for (branch_id, cutover_date) into one posted opening journal
                $journalId = DB::table('journals')
                    ->where('branch_id', $branchId)
                    ->where('source_type', 'opening_trial_balance')
                    ->where('date', $cutoverDate)
                    ->value('id');

                if (! is_numeric($journalId)) {
                    $journalId = DB::table('journals')->insertGetId([
                        'journal_no' => app(DocumentNumberContract::class)->next('journal_entry', $branchId),
                        'branch_id' => $branchId,
                        'date' => $cutoverDate,
                        'source_type' => 'opening_trial_balance',
                        'source_id' => $doc->id,
                        'status' => 'posted',
                        'total_debit' => $debit,
                        'total_credit' => $credit,
                        'memo' => 'Go-live Opening Trial Balance',
                        'posted_by' => $context->userId,
                        'posted_at' => $cutoverDate.' 00:00:00',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    /** @var object{total_debit: string, total_credit: string} $existing */
                    $existing = DB::table('journals')->where('id', (int) $journalId)->first(['total_debit', 'total_credit']);
                    DB::table('journals')->where('id', (int) $journalId)->update([
                        'total_debit' => (string) Rounding::money(BigDecimal::of($existing->total_debit)->plus(BigDecimal::of($debit))),
                        'total_credit' => (string) Rounding::money(BigDecimal::of($existing->total_credit)->plus(BigDecimal::of($credit))),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('journal_lines')->insert([
                    'journal_id' => (int) $journalId,
                    'branch_id' => $branchId,
                    'account_id' => (int) $acctId,
                    'debit' => $debit,
                    'credit' => $credit,
                    'memo' => ($row['memo'] ?? '') !== '' ? (string) $row['memo'] : $doc->document_no,
                    'created_at' => now(),
                ]);
            },
        );
    }
}
