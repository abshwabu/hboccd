<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Hr\Contracts\AttendanceLeaveServiceContract;
use App\Modules\Hr\Models\AttendanceRecord;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\LeaveBalance;
use App\Modules\Hr\Models\LeaveRequest;
use App\Modules\Hr\Models\LeaveType;
use App\Modules\Hr\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class]);
    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $this->staffUser = User::factory()->create();
    $this->manager = User::factory()->create();

    $this->employee = Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-ATT-01',
        'branch_id' => $this->sha->id,
        'full_name' => 'Hana Girma',
        'position' => 'Warehouse Picker',
        'department' => 'Warehouse',
        'hire_date' => '2026-01-01',
        'user_id' => $this->staffUser->id,
    ]);
});

test('attendance CSV import, leave approval with SoD and balance deduction, and shift assignment work end-to-end', function (): void {
    /** @var AttendanceLeaveServiceContract $svc */
    $svc = app(AttendanceLeaveServiceContract::class);

    // 1. CSV attendance import
    $csv = "employee_no,date,status,hours\nEMP-ATT-01,2026-12-01,present,8.00\nEMP-ATT-01,2026-12-02,late,7.50\n";
    expect($svc->importAttendanceCsv($this->sha->id, $csv, $this->manager))->toBe(2);
    expect(AttendanceRecord::withoutGlobalScopes()->where('employee_id', $this->employee->id)->count())->toBe(2);

    // 2. Leave type & balance
    $annual = LeaveType::query()->create(['name' => 'Annual Leave', 'paid' => true, 'annual_days' => 16, 'max_carry_over_days' => 5]);
    $bal = LeaveBalance::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'employee_id' => $this->employee->id,
        'leave_type_id' => $annual->id,
        'year' => 2026,
        'entitled_days' => '16.00',
        'used_days' => '0.00',
        'carried_over_days' => '0.00',
    ]);

    // 3. Request 3 days leave
    $req = $svc->requestLeave($this->sha->id, $this->employee->id, $annual->id, '2026-12-10', '2026-12-12', '3.00', $this->staffUser, 'Family');

    // SoD: requester cannot approve own leave
    expect(fn () => $svc->approveLeave($req, $this->staffUser))->toThrow(DomainException::class, 'Separation of duties');

    // Manager approves -> deducts 3 days & marks 3 attendance rows as 'leave'
    $approved = $svc->approveLeave($req, $this->manager);
    expect($approved->status)->toBe(LeaveRequest::STATUS_APPROVED);
    expect($bal->refresh()->used_days)->toBe('3.00');
    expect(AttendanceRecord::withoutGlobalScopes()->where('employee_id', $this->employee->id)->where('status', 'leave')->count())->toBe(3);

    // 4. Shift assignment
    $shift = Shift::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'name' => 'Morning Shift',
        'start_time' => '07:00:00',
        'end_time' => '15:00:00',
    ]);
    $assign = $svc->assignShift($this->sha->id, $this->employee->id, $shift->id, '2026-12-01');
    expect($assign->shift_id)->toBe($shift->id);
});
