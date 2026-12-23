<?php

use App\Models\User;
use Database\Seeders\FullPlatformDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('FullPlatformDemoSeeder seeds both branches, users, stock, sales, finance, fleet, HR, and KPIs idempotently', function (): void {
    // Run twice to verify full idempotency
    $this->seed(FullPlatformDemoSeeder::class);
    $this->seed(FullPlatformDemoSeeder::class);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');

    expect($shaId)->toBeGreaterThan(0)
        ->and($kofId)->toBeGreaterThan(0);

    // Global users exist and can access both branches
    $owner = User::query()->where('email', 'owner@hboccd.com')->first();
    $admin = User::query()->where('email', 'admin@hboccd.com')->first();
    expect($owner)->not->toBeNull()
        ->and($admin)->not->toBeNull()
        ->and(DB::table('branch_user')->where('user_id', $owner->id)->count())->toBe(2);

    // Both branches have full operational data
    foreach ([$shaId, $kofId] as $branchId) {
        expect(DB::table('branch_user')->where('branch_id', $branchId)->count())->toBeGreaterThanOrEqual(14);
        expect(DB::table('bank_accounts')->where('branch_id', $branchId)->count())->toBe(3);
        expect(DB::table('routes')->where('branch_id', $branchId)->count())->toBe(3);
        expect(DB::table('customers')->where('branch_id', $branchId)->count())->toBe(5);
        expect(DB::table('stock_balances')->where('branch_id', $branchId)->where('status', 'available')->sum('quantity_units'))->toBeGreaterThan(0);
        expect(DB::table('purchase_orders')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('gate_logs')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('sales_invoices')->where('branch_id', $branchId)->count())->toBe(4);
        expect(DB::table('bank_statement_lines')->where('branch_id', $branchId)->count())->toBe(3);
        expect(DB::table('operating_expenses')->where('branch_id', $branchId)->count())->toBe(3);
        expect(DB::table('vehicles')->where('branch_id', $branchId)->count())->toBe(3);
        expect(DB::table('fuel_logs')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('work_orders')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('incidents')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('employees')->where('branch_id', $branchId)->count())->toBe(4);
        expect(DB::table('leave_requests')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('payroll_runs')->where('branch_id', $branchId)->count())->toBe(1);
        expect(DB::table('kpi_snapshots')->where('branch_id', $branchId)->count())->toBe(5);
    }
});
