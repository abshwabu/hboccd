<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningCustomerPrepaidImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.customer_prepaid';
    }

    public function label(): string
    {
        return 'Opening Balances — Customer Prepaid Balances';
    }

    protected function category(): string
    {
        return 'customer_prepaid';
    }

    protected function amountColumn(): string
    {
        return 'amount';
    }

    public function headers(): array
    {
        return ['cutover_date', 'customer_code', 'reference_no', 'amount'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'customer_code' => 'CUST-SHA-001',
            'reference_no' => 'OPEN-PRE-0001',
            'amount' => '5000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'customer_code' => ['required', 'string', 'max:60'],
            'reference_no' => ['required', 'string', 'max:40'],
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
        $customerId = DB::table('customers')
            ->where('branch_id', $branchId)
            ->where('code', trim((string) $row['customer_code']))
            ->value('id');

        if (! is_numeric($customerId)) {
            throw new DomainException("Customer [{$row['customer_code']}] not found in branch #{$branchId}.");
        }

        $amount = (string) Rounding::money((string) $row['amount']);
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $amount,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $customerId, $row, $amount, $cutoverDate, $context): void {
                DB::table('payments')->insert([
                    'branch_id' => $branchId,
                    'payment_no' => strtoupper(trim((string) $row['reference_no'])),
                    'customer_id' => (int) $customerId,
                    'method' => 'prepaid',
                    'amount' => $amount,
                    'status' => 'confirmed',
                    'received_by' => $context->userId,
                    'confirmed_by' => $context->userId,
                    'confirmed_at' => $cutoverDate.' 00:00:00',
                    'notes' => "OpeningBalance {$doc->document_no}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
        );
    }
}
