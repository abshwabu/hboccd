<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Hr\Contracts\EmployeeServiceContract;
use App\Modules\Hr\Models\Employee;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Support\Exceptions\ImmutableDocumentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $hrRoleId = (int) DB::table('roles')->where('name', 'HR Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');

    $this->hr = User::factory()->create();
    $this->gm = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->staffUser = User::factory()->create(['is_active' => true]);

    DB::table('role_assignments')->insert([
        ['user_id' => $this->hr->id, 'role_id' => $hrRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);
});

test('employees cannot be deleted, termination deactivates linked user, sensitive fields are restricted to HR/Owner, and importer is registered', function (): void {
    /** @var EmployeeServiceContract $employees */
    $employees = app(EmployeeServiceContract::class);

    $emp = $employees->create([
        'employee_no' => 'EMP-SHA-001',
        'branch_id' => $this->sha->id,
        'full_name' => 'Kebede Alemu',
        'position' => 'Van Salesman',
        'department' => 'Sales',
        'hire_date' => '2026-01-10',
        'id_number' => 'ID-9988',
        'bank_account_ref' => 'CBO-1000111222',
        'pension_no' => 'PEN-7711',
        'base_salary' => '15000.00',
    ], $this->hr);

    // Link ERP user
    $emp = $employees->linkUser($emp, $this->staffUser, $this->hr);
    expect($emp->user_id)->toBe($this->staffUser->id);

    // Never deleted
    expect(fn () => $emp->delete())->toThrow(ImmutableDocumentException::class);

    // Sensitive fields visible to HR Officer & Owner, hidden from Cashier
    $hrView = $employees->serializeForViewer($emp, $this->hr);
    $gmView = $employees->serializeForViewer($emp, $this->gm);
    $cashierView = $employees->serializeForViewer($emp, $this->cashier);

    expect($hrView['base_salary'])->toBe('15000.00');
    expect($hrView['id_number'])->toBe('ID-9988');
    expect($gmView['bank_account_ref'])->toBe('CBO-1000111222');
    expect($cashierView)->not->toHaveKey('base_salary');
    expect($cashierView)->not->toHaveKey('id_number');
    expect($cashierView)->not->toHaveKey('bank_account_ref');

    // Terminating employee deactivates linked ERP user too
    $terminated = $employees->terminate($emp, $this->hr, 'Resigned');
    expect($terminated->status)->toBe(Employee::STATUS_TERMINATED);
    expect((bool) DB::table('users')->where('id', $this->staffUser->id)->value('is_active'))->toBeFalse();

    // Importer registered in Migration framework
    expect(app(ImportRegistryContract::class)->has('hr.employees'))->toBeTrue();
});
