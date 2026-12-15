<?php

namespace App\Modules\Hr\Models;

use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $payroll_run_id
 * @property int $employee_id
 * @property list<array<string, mixed>> $lines
 * @property string $gross
 * @property string $taxable
 * @property string $income_tax
 * @property string $pension_employee
 * @property string $pension_employer
 * @property string $loans_deducted
 * @property string $shortages_deducted
 * @property string $other_deductions
 * @property string $net
 */
class Payslip extends Model implements Printable
{
    use BelongsToBranch;

    protected $table = 'payslips';

    protected $fillable = [
        'branch_id',
        'payroll_run_id',
        'employee_id',
        'lines',
        'gross',
        'taxable',
        'income_tax',
        'pension_employee',
        'pension_employer',
        'loans_deducted',
        'shortages_deducted',
        'other_deductions',
        'net',
    ];

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'gross' => 'decimal:2',
            'taxable' => 'decimal:2',
            'income_tax' => 'decimal:2',
            'pension_employee' => 'decimal:2',
            'pension_employer' => 'decimal:2',
            'loans_deducted' => 'decimal:2',
            'shortages_deducted' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'net' => 'decimal:2',
        ];
    }

    public function printTemplate(): string
    {
        return 'hr.payslip';
    }

    public function toPrintData(): array
    {
        return [
            'payslip_id' => $this->id,
            'payroll_run_id' => $this->payroll_run_id,
            'employee_id' => $this->employee_id,
            'gross' => $this->gross,
            'taxable' => $this->taxable,
            'income_tax' => $this->income_tax,
            'pension_employee' => $this->pension_employee,
            'pension_employer' => $this->pension_employer,
            'loans_deducted' => $this->loans_deducted,
            'shortages_deducted' => $this->shortages_deducted,
            'other_deductions' => $this->other_deductions,
            'net' => $this->net,
            'lines' => $this->lines,
        ];
    }
}
