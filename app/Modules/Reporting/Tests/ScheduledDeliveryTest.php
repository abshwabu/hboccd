<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Reporting\Contracts\ReportSubscriptionServiceContract;
use App\Modules\Reporting\Mail\ScheduledReportMail;
use App\Modules\Reporting\Models\ReportSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('scheduled report subscriptions support daily/weekly/monthly PDF/Excel delivery and pre-configured defaults', function (): void {
    Mail::fake();
    Storage::fake('local');

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    $owner = User::factory()->create(['email' => 'owner@hboccd.test']);
    $sales = User::factory()->create(['email' => 'sales@hboccd.test']);

    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        ['user_id' => $owner->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $sales->id, 'role_id' => $ownerRoleId, 'branch_id' => $sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    /** @var ReportSubscriptionServiceContract $svc */
    $svc = app(ReportSubscriptionServiceContract::class);

    // Pre-configured defaults: weekly near-expiry to Sales (xlsx) & monthly KPI pack to Owner (pdf)
    [$nearExpirySub, $monthlyKpiSub] = $svc->seedDefaults($sales, $owner, $sha->id);

    expect($nearExpirySub->report_key)->toBe('ops.near_expiry');
    expect($nearExpirySub->frequency)->toBe(ReportSubscription::FREQ_WEEKLY);
    expect($nearExpirySub->format)->toBe(ReportSubscription::FORMAT_XLSX);
    expect($nearExpirySub->recipients)->toBe(['sales@hboccd.test']);

    expect($monthlyKpiSub->report_key)->toBe('ops.count_accuracy');
    expect($monthlyKpiSub->frequency)->toBe(ReportSubscription::FREQ_MONTHLY);
    expect($monthlyKpiSub->format)->toBe(ReportSubscription::FORMAT_PDF);
    expect($monthlyKpiSub->branch_id)->toBeNull();

    // Mark both due now and deliver
    $now = CarbonImmutable::parse('2026-07-01 08:00:00');
    $nearExpirySub->update(['next_run_at' => $now->subMinute()]);
    $monthlyKpiSub->update(['next_run_at' => $now->subMinute()]);

    $delivered = $svc->runDue($now, 'local');
    expect($delivered)->toBe(2);

    Mail::assertSent(ScheduledReportMail::class, 2);

    $nearExpirySub->refresh();
    $monthlyKpiSub->refresh();
    expect($nearExpirySub->last_sent_at?->toDateTimeString())->toBe('2026-07-01 08:00:00');
    expect($nearExpirySub->next_run_at?->toDateString())->toBe('2026-07-08');
    expect($monthlyKpiSub->next_run_at?->toDateString())->toBe('2026-08-01');
});
