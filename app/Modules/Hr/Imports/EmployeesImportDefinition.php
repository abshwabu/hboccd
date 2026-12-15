<?php

namespace App\Modules\Hr\Imports;

use App\Modules\Hr\Models\Employee;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\DTOs\ImportContext;
use Illuminate\Database\Eloquent\Model;

class EmployeesImportDefinition extends ImportDefinition
{
    public function type(): string
    {
        return 'hr.employees';
    }

    public function label(): string
    {
        return 'HR Employees';
    }

    public function headers(): array
    {
        return [
            'employee_no',
            'full_name',
            'position',
            'department',
            'hire_date',
            'contract_type',
            'phone',
            'id_number',
            'pension_no',
            'bank_account_ref',
            'base_salary',
        ];
    }

    public function sampleRow(): array
    {
        return [
            'employee_no' => 'EMP-SHA-001',
            'full_name' => 'Tadesse Bekele',
            'position' => 'Van Salesman',
            'department' => 'Sales',
            'hire_date' => '2026-01-15',
            'contract_type' => 'permanent',
            'phone' => '+251911223344',
            'id_number' => 'ET-ID-1001',
            'pension_no' => 'PEN-1001',
            'bank_account_ref' => 'CBO-1000222333',
            'base_salary' => '12000.00',
        ];
    }

    public function rules(): array
    {
        return [
            'employee_no' => ['required', 'string', 'max:64'],
            'full_name' => ['required', 'string', 'max:160'],
            'position' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', 'max:120'],
            'hire_date' => ['required', 'date'],
            'contract_type' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'id_number' => ['nullable', 'string', 'max:80'],
            'pension_no' => ['nullable', 'string', 'max:80'],
            'bank_account_ref' => ['nullable', 'string', 'max:120'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function naturalKey(array $row): string
    {
        return strtoupper(trim((string) ($row['employee_no'] ?? '')));
    }

    public function rowToModel(array $row, ImportContext $context): Model
    {
        $empNo = strtoupper(trim((string) $row['employee_no']));

        return Employee::withoutGlobalScopes()->updateOrCreate(
            ['employee_no' => $empNo],
            [
                'branch_id' => $context->branchId,
                'full_name' => trim((string) $row['full_name']),
                'position' => trim((string) $row['position']),
                'department' => trim((string) $row['department']),
                'hire_date' => trim((string) $row['hire_date']),
                'contract_type' => trim((string) ($row['contract_type'] ?? '')) ?: 'permanent',
                'phone' => $row['phone'] ?: null,
                'id_number' => $row['id_number'] ?: null,
                'pension_no' => $row['pension_no'] ?: null,
                'bank_account_ref' => $row['bank_account_ref'] ?: null,
                'base_salary' => is_numeric($row['base_salary'] ?? null) ? (string) $row['base_salary'] : '0.00',
            ],
        );
    }
}
