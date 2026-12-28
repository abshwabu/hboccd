<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use App\Modules\Reporting\Filament\Pages\OwnerDashboardPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('owner dashboard aggregates sales vs previous period, cash, stock, receivables, empties, claims, approvals/deviations, and KPI tiles', function (): void {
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

    /** @var OwnerDashboardContract $svc */
    $svc = app(OwnerDashboardContract::class);

    // Record KPI snapshots for 2026-06
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'count_accuracy', '99.4500', '99.0000', true);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'breakage_rate', '0.8000', '0.5000', false);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'fefo_compliance', '100.0000', '100.0000', true);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'grn_timeliness', '96.5000', '95.0000', true);
    $svc->recordKpiSnapshot($sha->id, '2026-06', 'empties_variance', '0.7500', '1.0000', false);

    $summary = $svc->summary($sha->id, '2026-06-01', '2026-06-30');

    expect($summary['date_from'])->toBe('2026-06-01');
    expect($summary['date_to'])->toBe('2026-06-30');
    expect($summary['previous_from'])->toBe('2026-05-02');
    expect($summary['previous_to'])->toBe('2026-05-31');
    expect($summary['cash_position']['total_etb'])->toBe('0.00');
    expect($summary['stock_value_etb'])->toBe('0.00');
    expect($summary['receivables']['total_etb'])->toBe('0.00');
    expect($summary['empties_exposure']['customer_cases'])->toBe(0);
    expect($summary['open_claims']['count'])->toBe(0);
    expect($summary['pending_approvals_and_exceptions']['pending_approvals'])->toBe(0);

    $tilesByKey = collect($summary['kpi_tiles'])->keyBy('metric_key');
    expect($tilesByKey['count_accuracy']['status'])->toBe('on_target');
    expect($tilesByKey['breakage_rate']['status'])->toBe('breach');
    expect($tilesByKey['fefo_compliance']['actual'])->toBe('100.00');
    expect($tilesByKey['empties_variance']['status'])->toBe('on_target');

    // Filament page access & dashboard property
    $this->actingAs($owner);
    expect(OwnerDashboardPage::canAccess())->toBeTrue();
    $page = new OwnerDashboardPage;
    $page->dateFrom = '2026-06-01';
    $page->dateTo = '2026-06-30';
    $page->consolidated = false;
    $pageData = $page->getDashboardProperty();
    expect($pageData['kpi_tiles'])->toHaveCount(5);
});

test('owner dashboard computes receivables and overdue balances from payment_allocations', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $invoiceId = DB::table('sales_invoices')->insertGetId([
        'invoice_no' => 'SHA-INV-0001',
        'branch_id' => $sha->id,
        'channel' => 'depot',
        'status' => 'posted',
        'net_due' => '10000.00',
        'due_date' => '2026-06-15',
        'posted_at' => '2026-06-01 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $paymentId = DB::table('payments')->insertGetId([
        'branch_id' => $sha->id,
        'payment_no' => 'SHA-PAY-0001',
        'invoice_id' => $invoiceId,
        'method' => 'cash',
        'amount' => '3500.00',
        'status' => 'confirmed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('payment_allocations')->insert([
        'branch_id' => $sha->id,
        'payment_id' => $paymentId,
        'invoice_id' => $invoiceId,
        'amount' => '3500.00',
        'allocated_at' => '2026-06-05 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var OwnerDashboardContract $svc */
    $svc = app(OwnerDashboardContract::class);
    $summary = $svc->summary($sha->id, '2026-06-01', '2026-06-30');

    expect($summary['receivables']['total_etb'])->toBe('6500.00');
    expect($summary['receivables']['overdue_etb'])->toBe('6500.00');
});
