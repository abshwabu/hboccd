<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\DTOs\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('all 57 catalogue reports are registered and execute cleanly without SQL or schema errors', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create();
    $roleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $roleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var ReportRegistryContract $registry */
    $registry = app(ReportRegistryContract::class);
    /** @var ReportRunnerContract $runner */
    $runner = app(ReportRunnerContract::class);

    $all = $registry->all();
    expect(count($all))->toBe(57);

    $filters = new ReportFilters(
        dateFrom: '2026-06-01',
        dateTo: '2026-06-30',
        branchId: $sha->id,
        consolidated: false,
    );

    foreach (array_keys($all) as $key) {
        $result = $runner->run($key, $filters, $owner);
        expect($result->reportKey)->toBe($key);
        expect($result->columns)->not->toBeEmpty();
    }
});
