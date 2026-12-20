<?php

namespace App\Modules\Migration\Imports;

use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Models\OpeningBalance;
use App\Support\Rounding;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OpeningEmployeeLoansImportDefinition extends OpeningBalanceImportDefinition
{
    public function type(): string
    {
        return 'opening.employee_loans';
    }

    public function label(): string
    {
        return 'Opening Balances — Employee Loans & Advances';
    }

    protected function category(): string
    {
        return 'employee_loan';
    }

    protected function amountColumn(): string
    {
        return 'balance';
    }

    public function headers(): array
    {
        return ['cutover_date', 'employee_code', 'reference_no', 'type', 'principal', 'balance', 'monthly_deduction'];
    }

    public function sampleRow(): array
    {
        return [
            'cutover_date' => '2026-07-01',
            'employee_code' => 'EMP-001',
            'reference_no' => 'OPEN-LN-001',
            'type' => 'loan',
            'principal' => '10000.00',
            'balance' => '6000.00',
            'monthly_deduction' => '1000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'cutover_date' => ['required', 'date'],
            'employee_code' => ['required', 'string', 'max:40'],
            'reference_no' => ['required', 'string', 'max:64'],
            'type' => ['required', 'in:loan,advance'],
            'principal' => ['required', 'numeric', 'gt:0'],
            'balance' => ['required', 'numeric', 'gt:0'],
            'monthly_deduction' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['reference_no'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $branchId = (int) $context->branchId;
        $empId = DB::table('employees')
            ->where('branch_id', $branchId)
            ->where('employee_no', trim((string) $row['employee_code']))
            ->value('id');

        if (! is_numeric($empId)) {
            throw new DomainException("Employee [{$row['employee_code']}] not found in branch #{$branchId}.");
        }

        $principal = (string) Rounding::money((string) $row['principal']);
        $balance = (string) Rounding::money((string) $row['balance']);
        $monthly = (string) Rounding::money((string) $row['monthly_deduction']);
        $cutoverDate = (string) $row['cutover_date'];

        return $this->postOnce(
            row: $row,
            context: $context,
            cutoverDate: $cutoverDate,
            amountEtb: $balance,
            qty: 1,
            onCreate: static function (OpeningBalance $doc) use ($branchId, $empId, $row, $principal, $balance, $monthly, $cutoverDate): void {
                DB::table('loans_advances')->insert([
                    'branch_id' => $branchId,
                    'employee_id' => (int) $empId,
                    'type' => (string) $row['type'],
                    'principal' => $principal,
                    'balance' => $balance,
                    'monthly_deduction' => $monthly,
                    'issued_on' => $cutoverDate,
                    'status' => 'active',
                    'notes' => "OpeningBalance {$doc->document_no}",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            },
        );
    }
}
