<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Filament\Pages\HrDashboardPage;
use App\Modules\Hr\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
