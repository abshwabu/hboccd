<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningSupplierClaimsImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.supplier_claims';
    }

    public function label(): string
    {
        return 'Opening Balances — Open Supplier Claims';
    }

    protected function category(): string
    {
        return 'supplier_claim';
    }

    protected function amountColumn(): string
    {
        return 'amount';
    }

    public function headers(): array
    {
        return ['cutover_date', 'supplier_code', 'claim_no', 'claim_type', 'qty_cases', 'amount', 'deadline'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'supplier_code' => 'EABSC',
            'claim_no' => 'OPEN-CLM-0001',
            'claim_type' => 'damage',
            'qty_cases' => 10,
            'amount' => '4500.00',
            'deadline' => '2026-07-31',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'supplier_code' => ['required', 'string', 'max:60'],
            'claim_no' => ['required', 'string', 'max:60'],
            'claim_type' => ['required', 'in:shortage,damage,quality,expiry'],
            'qty_cases' => ['required', 'integer', 'min:0'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'deadline' => ['required', 'date'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['claim_no'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $branchId = (int) $context->branchId;
        $supplierId = DB::table('suppliers')->where('code', trim((string) $row['supplier_code']))->value('id');
        if (! is_numeric($supplierId)) {
            throw new DomainException("Supplier [{$row['supplier_code']}] not found.");
        }

        $amount = (string) Rounding::money((string) $row['amount']);
        $qtyCases = (int) $row['qty_cases'];
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $amount,
            qty: $qtyCases,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $supplierId, $row, $qtyCases, $amount, $cutoverDate, $context): void {
                DB::table('claims')->insert([
                    'branch_id' => $branchId,
                    'claim_no' => strtoupper(trim((string) $row['claim_no'])),
                    'supplier_id' => (int) $supplierId,
                    'qty_cases' => $qtyCases,
                    'claim_type' => (string) $row['claim_type'],
                    'amount' => $amount,
                    'delivery_date' => $cutoverDate,
                    'deadline' => (string) $row['deadline'],
                    'status' => 'open',
                    'created_by' => $context->userId,
                    'notes' => "OpeningBalance {$doc->document_no}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
        );
    }
}
