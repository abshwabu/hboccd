<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Hr\Contracts\EmployeeServiceContract;
use App\Modules\Hr\Contracts\OperatorLicenceCheck;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Events\PayrollPosted;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShortageRecovery;
use App\Modules\Hr\Services\PayrollCalculator;
use App\Modules\Van\Events\ShortageRecoveryRequested;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $this->kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $hrRoleId = (int) DB::table('roles')->where('name', 'HR Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');

    $this->hr = User::factory()->create();
    $this->gm = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->salesmanUser = User::factory()->create(['is_active' => true]);

    DB::table('role_assignments')->insert([
        ['user_id' => $this->hr->id, 'role_id' => $hrRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);
});

test('PayrollCalculator with TEST-ONLY bands computes exact progressive tax (450), pension (420), and net (5,130)', function (): void {
    $calc = new PayrollCalculator;

    // TEST-ONLY fixture bands (not real statutory rates)
    $testBands = [
        ['from_amount' => '0.00', 'to_amount' => '2000.00', 'rate_pct' => '0', 'deduction' => '0.00'],
        ['from_amount' => '2000.01', 'to_amount' => '5000.00', 'rate_pct' => '10', 'deduction' => '200.00'],
        ['from_amount' => '5000.01', 'to_amount' => null, 'rate_pct' => '15', 'deduction' => '450.00'],
    ];

    // Gross 6,000 -> tax = 6,000 * 15% - 450 = 450.00; pension emp 7% = 420.00, er 11% = 660.00; net = 5,130.00
    $res = $calc->calculate(
        basic: '6000.00',
        earnings: [],
        overtimePay: '0.00',
        taxBands: $testBands,
        employeePensionPct: '7.00',
        employerPensionPct: '11.00',
    );

    expect($res['gross'])->toBe('6000.00');
    expect($res['income_tax'])->toBe('450.00');
    expect($res['pension_employee'])->toBe('420.00');
    expect($res['pension_employer'])->toBe('660.00');
    expect($res['net'])->toBe('5130.00');
});

test('shortage recovery requires approval before deduction, loan balance decreases on post, proposer cannot approve, and posted run is immutable', function (): void {
    Event::fake([PayrollPosted::class]);

    $emp = Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-ACC-01',
        'branch_id' => $this->sha->id,
        'full_name' => 'Girma Tadesse',
        'position' => 'Van Salesman',
        'department' => 'Sales',
        'hire_date' => '2026-01-01',
        'user_id' => $this->salesmanUser->id,
        'base_salary' => '6000.00',
    ]);

    DB::table('income_tax_bands')->insert([
        ['effective_from' => '2026-01-01', 'from_amount' => '0.00', 'to_amount' => '2000.00', 'rate_pct' => '0.00', 'deduction' => '0.00', 'created_at' => now(), 'updated_at' => now()],
        ['effective_from' => '2026-01-01', 'from_amount' => '2000.01', 'to_amount' => '5000.00', 'rate_pct' => '10.00', 'deduction' => '200.00', 'created_at' => now(), 'updated_at' => now()],
        ['effective_from' => '2026-01-01', 'from_amount' => '5000.01', 'to_amount' => null, 'rate_pct' => '15.00', 'deduction' => '450.00', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('pension_rates')->insert([
        ['effective_from' => '2026-01-01', 'employee_pct' => '7.00', 'employer_pct' => '11.00', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $loanId = (int) DB::table('loans_advances')->insertGetId([
        'branch_id' => $this->sha->id,
        'employee_id' => $emp->id,
        'amount' => '1000.00',
        'monthly_deduction' => '250.00',
        'balance' => '1000.00',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Shortage recovery event creates pending record (NOT deducted while pending)
    ShortageRecoveryRequested::dispatch($this->sha->id, 777, 1, 1, $this->salesmanUser->id, '150.00', 'cash', 'recover_from_salesman');
    /** @var HrShortageRecovery $rec */
    $rec = HrShortageRecovery::withoutGlobalScopes()->where('van_shortage_recovery_id', 777)->firstOrFail();
    expect($rec->status)->toBe(HrShortageRecovery::STATUS_PENDING);

    /** @var PayrollRunServiceContract $svc */
    $svc = app(PayrollRunServiceContract::class);
    $runPending = $svc->calculateRun($this->sha->id, '2026-12', '2026-12-30', $this->hr);
    expect($runPending->payslips->firstOrFail()->shortages_deducted)->toBe('0.00');

    // Approve shortage recovery -> recalculated run deducts 150.00
    $svc->approveShortageRecovery($rec, $this->gm);
    $run = $svc->calculateRun($this->sha->id, '2026-12', '2026-12-30', $this->hr);
    expect($run->payslips->firstOrFail()->shortages_deducted)->toBe('150.00');
    expect($run->payslips->firstOrFail()->loans_deducted)->toBe('250.00');

    // Proposer cannot approve
    expect(fn () => $svc->approveRun($run, $this->hr))->toThrow(DomainException::class, 'Separation of duties');

    $run = $svc->approveRun($run, $this->gm);
    $run = $svc->postRun($run, $this->gm);

    // Loan balance decreased from 1000.00 to 750.00
    expect((string) DB::table('loans_advances')->where('id', $loanId)->value('balance'))->toBe('750');
    Event::assertDispatchedTimes(PayrollPosted::class, 1);

    // Posted run is immutable
    expect(fn () => $run->update(['period' => '2027-01']))->toThrow(ImmutableDocumentException::class);
    expect(fn () => $run->delete())->toThrow(ImmutableDocumentException::class);
});

test('expired forklift licence fails OperatorLicenceCheck, termination deactivates user, branch isolation holds, and salary is hidden from non-HR roles', function (): void {
    /** @var EmployeeServiceContract $employees */
    $employees = app(EmployeeServiceContract::class);
    /** @var OperatorLicenceCheck $licences */
    $licences = app(OperatorLicenceCheck::class);

    $shaEmp = $employees->create([
        'employee_no' => 'EMP-SHA-99',
        'branch_id' => $this->sha->id,
        'full_name' => 'Shashemene Operator',
        'position' => 'Forklift Operator',
        'department' => 'Warehouse',
        'hire_date' => '2026-01-01',
        'user_id' => $this->salesmanUser->id,
        'base_salary' => '9500.00',
    ], $this->hr);

    $employees->create([
        'employee_no' => 'EMP-KOF-99',
        'branch_id' => $this->kof->id,
        'full_name' => 'Kofele Operator',
        'position' => 'Forklift Operator',
        'department' => 'Warehouse',
        'hire_date' => '2026-01-01',
        'base_salary' => '9000.00',
    ], $this->hr);

    // Branch isolation: SHA context sees only SHA employee
    expect(Employee::query()->pluck('employee_no')->all())->toBe(['EMP-SHA-99']);

    // Salary hidden from Cashier (non-HR)
    expect($employees->serializeForViewer($shaEmp, $this->cashier))->not->toHaveKey('base_salary');
    expect($employees->serializeForViewer($shaEmp, $this->hr)['base_salary'])->toBe('9500.00');

    // Expired forklift licence fails OperatorLicenceCheck
    $now = CarbonImmutable::parse('2026-12-15', 'Africa/Addis_Ababa');
    DB::table('licences')->insert([
        'branch_id' => $this->sha->id,
        'employee_id' => $shaEmp->id,
        'type' => 'forklift',
        'number' => 'FL-EXP-1',
        'expires_on' => $now->subDay()->toDateString(),
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    expect($licences->hasValidLicence($this->salesmanUser->id, 'forklift', $now))->toBeFalse();

    // Terminated employee's user is deactivated
    $employees->terminate($shaEmp, $this->hr, 'End of contract');
    expect((bool) DB::table('users')->where('id', $this->salesmanUser->id)->value('is_active'))->toBeFalse();
});
