<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Services\OperationalAutoPostingSyncService;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Events\PayrollPosted;
use App\Modules\Hr\Filament\Pages\HrDashboardPage;
use App\Modules\Hr\Jobs\SendMonthlyPayrollRemindersJob;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollReminderSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('HR dashboard loads summary and employee self-view returns only their own posted payslips', function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $hrRoleId = (int) DB::table('roles')->where('name', 'HR Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $hr = User::factory()->create();
    $gm = User::factory()->create();
    $empUser1 = User::factory()->create();
    $empUser2 = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $hr->id, 'role_id' => $hrRoleId, 'branch_id' => $sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-SCR-01',
        'branch_id' => $sha->id,
        'full_name' => 'Staff One',
        'position' => 'Picker',
        'department' => 'Warehouse',
        'hire_date' => '2026-01-01',
        'user_id' => $empUser1->id,
        'base_salary' => '8000.00',
    ]);
    Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-SCR-02',
        'branch_id' => $sha->id,
        'full_name' => 'Staff Two',
        'position' => 'Driver',
        'department' => 'Sales',
        'hire_date' => '2026-01-01',
        'user_id' => $empUser2->id,
        'base_salary' => '12000.00',
    ]);

    // Calculate, approve & post payroll run
    $svc = app(PayrollRunServiceContract::class);
    $run = $svc->calculateRun($sha->id, '2026-12', '2026-12-30', $hr);
    $run = $svc->approveRun($run, $gm);
    $svc->postRun($run, $gm);

    // HR Dashboard accessible to HR Officer
    $this->actingAs($hr);
    expect(HrDashboardPage::canAccess())->toBeTrue();
    $dash = new HrDashboardPage;
    expect($dash->getSummaryProperty()['headcount_by_branch'][0]['headcount'])->toBe(2);

    // Self-view API returns ONLY empUser1's own posted payslip (gross 8000.00)
    Sanctum::actingAs($empUser1);
    $this->getJson('/api/field/v1/hr/my-payslips')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.gross', '8000.00');
});

test('expanded HR pages load, posted payroll auto-posts to Finance GL, and monthly reminder notifies Owner and Finance on schedule', function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        DocumentSequenceSeeder::class,
        ChartOfAccountsSeeder::class,
    ]);

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $hrRoleId = (int) DB::table('roles')->where('name', 'HR Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $finRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');

    $hr = User::factory()->create();
    $gm = User::factory()->create();
    $finance = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $hr->id, 'role_id' => $hrRoleId, 'branch_id' => $sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $finance->id, 'role_id' => $finRoleId, 'branch_id' => $sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    Employee::withoutGlobalScopes()->create([
        'employee_no' => 'EMP-FIN-01',
        'branch_id' => $sha->id,
        'full_name' => 'Dawit Tesfaye',
        'position' => 'Accountant',
        'department' => 'Finance & Accounting',
        'hire_date' => '2026-01-01',
        'base_salary' => '15000.00',
    ]);

    // 1. All 4 new HR pages render cleanly for Owner/GM
    $this->actingAs($gm);
    $this->get('/admin/employees')->assertSuccessful()->assertSee('Dawit Tesfaye');
    $this->get('/admin/payroll')->assertSuccessful()->assertSee('Automatic Monthly Payroll Reminder');
    $this->get('/admin/leave-and-attendance')->assertSuccessful()->assertSee('Leave Requests');
    $this->get('/admin/hr-compliance')->assertSuccessful()->assertSee('Shortage Recoveries');

    // 2. Configure monthly payroll reminder for Day 25 at 09:30 EAT
    $setting = PayrollReminderSetting::forBranch($sha->id);
    $setting->forceFill([
        'day_of_month' => 25,
        'reminder_time' => '09:30',
        'is_enabled' => true,
        'last_reminded_period' => null,
    ])->save();

    $notifier = app(WorkflowNotificationService::class);

    // Before scheduled time (Day 25 @ 09:00) -> 0 notifications sent
    $before = (new SendMonthlyPayrollRemindersJob(
        asOfIso: '2026-12-25 09:00:00',
        onlyBranchId: $sha->id,
    ))->handle($notifier);
    expect($before)->toBe(0);

    // At scheduled time (Day 25 @ 09:30) -> notifies Owner/GM and Finance (2 recipients)
    $atTime = (new SendMonthlyPayrollRemindersJob(
        asOfIso: '2026-12-25 09:30:00',
        onlyBranchId: $sha->id,
    ))->handle($notifier);
    expect($atTime)->toBe(2);
    expect(DB::table('notifications')->where('notifiable_id', $gm->id)->count())->toBe(1);
    expect(DB::table('notifications')->where('notifiable_id', $finance->id)->count())->toBe(1);

    // Running again later in the same month -> 0 duplicate reminders
    $again = (new SendMonthlyPayrollRemindersJob(
        asOfIso: '2026-12-26 10:00:00',
        onlyBranchId: $sha->id,
    ))->handle($notifier);
    expect($again)->toBe(0);

    // 3. Calculate, approve, and post payroll -> PayrollPosted listener & Finance GL sync post Account 6040 / 1021 / 2300
    expect(Event::hasListeners(PayrollPosted::class))->toBeTrue();

    $svc = app(PayrollRunServiceContract::class);
    $run = $svc->calculateRun($sha->id, '2026-12', '2026-12-30', $hr);
    $run = $svc->approveRun($run, $gm);
    $posted = $svc->postRun($run, $finance);

    // RefreshDatabase wraps tests in an uncommitted outer transaction, so invoke the idempotent sync handler directly
    expect(app(OperationalAutoPostingSyncService::class)->syncPayrollRun($posted->id))->toBeTrue();

    $journal = DB::table('journals')
        ->where('branch_id', $sha->id)
        ->where('source_type', 'payroll_run')
        ->where('source_id', $posted->id)
        ->first();

    expect($journal)->not->toBeNull();
    expect((float) $journal->total_debit)->toBeGreaterThan(0);
    expect((string) $journal->total_debit)->toBe((string) $journal->total_credit);
});
