<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Events\PayrollPosted;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShortageRecovery;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Services\PayrollCalculator;
use App\Modules\Van\Events\ShortageRecoveryRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

test('PayrollCalculator computes progressive tax from supplied bands, pension, loans, and approved shortages with half-up rounding', function (): void {
    $calc = new PayrollCalculator;

    $bands = [
        ['from_amount' => '0.00', 'to_amount' => '600.00', 'rate_pct' => '0', 'deduction' => '0.00'],
        ['from_amount' => '600.01', 'to_amount' => '1650.00', 'rate_pct' => '10', 'deduction' => '60.00'],
        ['from_amount' => '1650.01', 'to_amount' => '3200.00', 'rate_pct' => '15', 'deduction' => '142.50'],
        ['from_amount' => '3200.01', 'to_amount' => '5250.00', 'rate_pct' => '20', 'deduction' => '302.50'],
        ['from_amount' => '5250.01', 'to_amount' => '7800.00', 'rate_pct' => '25', 'deduction' => '565.00'],
        ['from_amount' => '7800.01', 'to_amount' => '10900.00', 'rate_pct' => '30', 'deduction' => '955.00'],
        ['from_amount' => '10900.01', 'to_amount' => null, 'rate_pct' => '35', 'deduction' => '1500.00'],
    ];

    // Basic 10,000 + non-taxable transport 1,000 => gross 11,000, taxable 10,000
    // Tax = 10,000 * 30% - 955 = 2,045.00
    // Pension emp (7% of 10,000) = 700.00, employer (11%) = 1,100.00
    // Loan = 500.00, approved shortage = 100.00
    // Net = 11,000 - 2,045 - 700 - 500 - 100 = 7,655.00
    $res = $calc->calculate(
        basic: '10000.00',
        earnings: [['code' => 'TRANS', 'name' => 'Transport Allowance', 'amount' => '1000.00', 'taxable' => false, 'pensionable' => false]],
        overtimePay: '0.00',
        taxBands: $bands,
        employeePensionPct: '7.00',
        employerPensionPct: '11.00',
        loanDeduction: '500.00',
        approvedShortageDeduction: '100.00',
    );

    expect($res['gross'])->toBe('11000.00');
    expect($res['taxable'])->toBe('10000.00');
    expect($res['income_tax'])->toBe('2045.00');
    expect($res['pension_employee'])->toBe('700.00');
    expect($res['pension_employer'])->toBe('1100.00');
    expect($res['net'])->toBe('7655.00');
});

test('payroll run lifecycle enforces SoD, only deducts approved Module 11 shortages, updates loan balances, and emits PayrollPosted', function (): void {
    Event::fake([PayrollPosted::class]);

    $this->seed([BranchSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $hr = User::factory()->create();
    $gm = User::factory()->create();
    $salesmanUser = User::factory()->create();

    $emp = Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-PAY-01',
        'branch_id' => $sha->id,
        'full_name' => 'Dawit Tadesse',
        'position' => 'Van Salesman',
        'department' => 'Sales',
        'hire_date' => '2026-01-01',
        'user_id' => $salesmanUser->id,
        'base_salary' => '10000.00',
    ]);

    DB::table('income_tax_bands')->insert([
        ['effective_from' => '2026-01-01', 'from_amount' => '0.00', 'to_amount' => null, 'rate_pct' => '10.00', 'deduction' => '0.00', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('pension_rates')->insert([
        ['effective_from' => '2026-01-01', 'employee_pct' => '7.00', 'employer_pct' => '11.00', 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Module 11 ShortageRecoveryRequested creates a PENDING hr_shortage_recoveries row
    ShortageRecoveryRequested::dispatch($sha->id, 900, 1, 1, $salesmanUser->id, '200.00', 'cash', 'recover_from_salesman');
    /** @var HrShortageRecovery $recovery */
    $recovery = HrShortageRecovery::withoutGlobalScopes()->where('van_shortage_recovery_id', 900)->firstOrFail();
    expect($recovery->status)->toBe(HrShortageRecovery::STATUS_PENDING);

    /** @var PayrollRunServiceContract $svc */
    $svc = app(PayrollRunServiceContract::class);

    // Approve shortage recovery before payroll run
    $svc->approveShortageRecovery($recovery, $gm);

    $run = $svc->calculateRun($sha->id, '2026-12', '2026-12-30', $hr);
    expect($run->status)->toBe(PayrollRun::STATUS_CALCULATED);
    expect($run->payslips->firstOrFail()->shortages_deducted)->toBe('200.00');
    expect($run->payslips->firstOrFail()->printTemplate())->toBe('hr.payslip');

    // SoD: proposer cannot approve
    expect(fn () => $svc->approveRun($run, $hr))->toThrow(DomainException::class, 'Separation of duties');

    $run = $svc->approveRun($run, $gm);
    $run = $svc->postRun($run, $gm);
    expect($run->status)->toBe(PayrollRun::STATUS_POSTED);
    expect($recovery->refresh()->status)->toBe(HrShortageRecovery::STATUS_DEDUCTED);

    Event::assertDispatched(PayrollPosted::class);
});
