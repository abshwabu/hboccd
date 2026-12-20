<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningBankCashBalancesImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.bank_cash_balances';
    }

    public function label(): string
    {
        return 'Opening Balances — Bank & Cash Balances';
    }

    protected function category(): string
    {
        return 'bank_cash';
    }

    protected function amountColumn(): string
    {
        return 'amount';
    }

    public function headers(): array
    {
        return ['cutover_date', 'account_code', 'offset_account_code', 'reference_no', 'amount'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'account_code' => '1010',
            'offset_account_code' => '3900',
            'reference_no' => 'OPEN-CASH-001',
            'amount' => '75000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'account_code' => ['required', 'string', 'max:32'],
            'offset_account_code' => ['required', 'string', 'max:32'],
            'reference_no' => ['required', 'string', 'max:64'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['reference_no'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $branchId = (int) $context->branchId;
        $acctId = DB::table('accounts')->where('code', trim((string) $row['account_code']))->value('id');
        $offsetId = DB::table('accounts')->where('code', trim((string) $row['offset_account_code']))->value('id');

        if (! is_numeric($acctId) || ! is_numeric($offsetId)) {
            throw new DomainException("Account [{$row['account_code']}] or offset [{$row['offset_account_code']}] not found.");
        }

        $amount = (string) Rounding::money((string) $row['amount']);
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $amount,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $acctId, $offsetId, $amount, $cutoverDate, $context): void {
                $journalId = DB::table('journals')->insertGetId([
                    'journal_no' => app(DocumentNumberContract::class)->next('journal_entry', $branchId),
                    'branch_id' => $branchId,
                    'date' => $cutoverDate,
                    'source_type' => OpeningBalance::class,
                    'source_id' => $doc->id,
                    'status' => 'posted',
                    'total_debit' => $amount,
                    'total_credit' => $amount,
                    'memo' => "Opening bank/cash balance {$doc->document_no}",
                    'posted_by' => $context->userId,
                    'posted_at' => $cutoverDate.' 00:00:00',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('journal_lines')->insert([
                    ['journal_id' => $journalId, 'branch_id' => $branchId, 'account_id' => (int) $acctId, 'debit' => $amount, 'credit' => '0.00', 'memo' => $doc->document_no, 'created_at' => now()],
                    ['journal_id' => $journalId, 'branch_id' => $branchId, 'account_id' => (int) $offsetId, 'debit' => '0.00', 'credit' => $amount, 'memo' => $doc->document_no, 'created_at' => now()],
                ]);
            },
        );
    }
}
