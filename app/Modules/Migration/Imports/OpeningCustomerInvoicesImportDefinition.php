<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningCustomerInvoicesImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.customer_invoices';
    }

    public function label(): string
    {
        return 'Opening Balances — Customer Open Invoices';
    }

    protected function category(): string
    {
        return 'customer_invoice';
    }

    protected function amountColumn(): string
    {
        return 'net_due';
    }

    public function headers(): array
    {
        return ['cutover_date', 'customer_code', 'invoice_no', 'due_date', 'net_due', 'channel'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'customer_code' => 'CUST-SHA-001',
            'invoice_no' => 'OPEN-INV-0001',
            'due_date' => '2026-07-15',
            'net_due' => '12500.00',
            'channel' => 'depot',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'customer_code' => ['required', 'string', 'max:60'],
            'invoice_no' => ['required', 'string', 'max:40'],
            'due_date' => ['required', 'date'],
            'net_due' => ['required', 'numeric', 'gt:0'],
            'channel' => ['nullable', 'in:depot,van,delivery'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['invoice_no'] ?? '')));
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

        $netDue = (string) Rounding::money((string) $row['net_due']);
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $netDue,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $customerId, $row, $netDue, $cutoverDate, $context): void {
                DB::table('sales_invoices')->insert([
                    'invoice_no' => strtoupper(trim((string) $row['invoice_no'])),
                    'branch_id' => $branchId,
                    'customer_id' => (int) $customerId,
                    'channel' => ($row['channel'] ?? '') !== '' ? (string) $row['channel'] : 'depot',
                    'status' => 'posted',
                    'goods_pre_vat' => $netDue,
                    'vat_total' => '0.00',
                    'goods_incl_vat' => $netDue,
                    'deposit_total' => '0.00',
                    'empties_credit_total' => '0.00',
                    'net_due' => $netDue,
                    'due_date' => (string) $row['due_date'],
                    'created_by' => $context->userId,
                    'posted_by' => $context->userId,
                    'posted_at' => $cutoverDate.' 00:00:00',
                    'notes' => "OpeningBalance {$doc->document_no}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
        );
    }
}
