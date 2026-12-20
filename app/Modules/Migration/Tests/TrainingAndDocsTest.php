<?php

use App\Modules\Core\Models\Branch;
use App\Modules\Migration\Database\Seeders\TrainingDemoBranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('TrainingDemoBranchSeeder idempotently seeds TRN branch, role users, customers, and vehicles', function (): void {
    $this->seed(TrainingDemoBranchSeeder::class);
    $this->seed(TrainingDemoBranchSeeder::class); // idempotent re-run

    $trn = Branch::query()->where('code', 'TRN')->first();
    expect($trn)->not->toBeNull();
    expect(DB::table('customers')->where('branch_id', $trn->id)->count())->toBe(2);
    expect(DB::table('vehicles')->where('branch_id', $trn->id)->count())->toBe(1);
    expect(DB::table('users')->where('email', 'owner@training.hboccd.test')->exists())->toBeTrue();
    expect(DB::table('users')->where('email', 'salesman@training.hboccd.test')->exists())->toBeTrue();
});

test('go-live runbook and all role-based quick guides exist with required sections', function (): void {
    $runbook = base_path('docs/GO_LIVE.md');
    expect(file_exists($runbook))->toBeTrue();
    $content = (string) file_get_contents($runbook);
    expect($content)->toContain('Pilot Branch First')
        ->toContain('erp:cutover:freeze')
        ->toContain('erp:cutover:check')
        ->toContain('erp:cutover:open')
        ->toContain('Rollback Procedure')
        ->toContain('Pilot Branch Checklist');

    $guides = [
        'owner-gm.md',
        'branch-manager.md',
        'storekeeper-warehouse.md',
        'cashier-depot-sales.md',
        'van-salesman-driver.md',
        'finance-accountant.md',
        'gate-officer.md',
        'admin-guide.md',
    ];

    foreach ($guides as $guide) {
        expect(file_exists(base_path('docs/guides/'.$guide)))->toBeTrue();
    }
});
