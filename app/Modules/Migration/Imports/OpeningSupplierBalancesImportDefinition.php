<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningSupplierBalancesImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.supplier_balances';
    }

    public function label(): string
    {
        return 'Opening Balances — Supplier Balances';
    }

    protected function category(): string
    {
        return 'supplier_balance';
    }

    protected function amountColumn(): string
    {
        return 'amount';
    }

    public function headers(): array
    {
        return ['cutover_date', 'supplier_code', 'reference_no', 'side', 'amount'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'supplier_code' => 'EABSC',
            'reference_no' => 'OPEN-SUP-0001',
            'side' => 'credit',
            'amount' => '150000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'supplier_code' => ['required', 'string', 'max:60'],
            'reference_no' => ['required', 'string', 'max:80'],
            'side' => ['required', 'in:debit,credit'],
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
        $supplierId = DB::table('suppliers')->where('code', trim((string) $row['supplier_code']))->value('id');
        if (! is_numeric($supplierId)) {
            throw new DomainException("Supplier [{$row['supplier_code']}] not found.");
        }

        $amount = (string) Rounding::money((string) $row['amount']);
        $side = strtolower(trim((string) $row['side']));
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $amount,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $supplierId, $side, $amount, $cutoverDate, $context): void {
                DB::table('supplier_ledger')->insert([
                    'branch_id' => $branchId,
                    'supplier_id' => (int) $supplierId,
                    'entry_type' => 'opening',
                    'entry_date' => $cutoverDate,
                    'debit' => $side === 'debit' ? $amount : '0.00',
                    'credit' => $side === 'credit' ? $amount : '0.00',
                    'reference_type' => OpeningBalance::class,
                    'reference_id' => $doc->id,
                    'reference_no' => $doc->document_no,
                    'user_id' => $context->userId,
                    'notes' => 'Go-live opening supplier balance',
                    'created_at' => now(),
                ]);
            },
        );
    }
}
