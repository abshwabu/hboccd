<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Reporting\Contracts\ReportDefinition;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\DTOs\ReportColumn;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\Filament\Pages\ReportViewerPage;
use App\Modules\Reporting\Jobs\GenerateHeavyReportJob;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

function sampleSalesMarginReport(): ReportDefinition
{
    return new class implements ReportDefinition
    {
        public function key(): string
        {
            return 'test.sales_margin';
        }

        public function title(): string
        {
            return 'Sales & Margin Summary';
        }

        public function permission(): string
        {
            return 'reporting.reports.view';
        }

        public function columns(): array
        {
            return [
                new ReportColumn('sku', 'SKU', 'string'),
                new ReportColumn('revenue', 'Revenue (ETB)', 'money'),
                new ReportColumn('cost', 'COGS (ETB)', 'money', requiresCostPermission: true),
                new ReportColumn('margin', 'Gross Margin (ETB)', 'money', requiresCostPermission: true),
            ];
        }

        public function query(ReportFilters $filters): array
        {
            return [
                ['sku' => 'COKE-300', 'revenue' => '5000.00', 'cost' => '3500.00', 'margin' => '1500.00'],
                ['sku' => 'FANTA-300', 'revenue' => '3000.00', 'cost' => '2100.00', 'margin' => '900.00'],
            ];
        }

        public function summary(array $rows, ReportFilters $filters): array
        {
            return [
                'revenue' => '8000.00',
                'cost' => '5600.00',
                'margin' => '2400.00',
            ];
        }

        public function isHeavy(ReportFilters $filters): bool
        {
            return $filters->dateSpanDays() > 93;
        }
    };
}

test('report framework enforces view_cost, consolidated branch rules, sorting, Excel/PDF exports, and queued heavy reports', function (): void {
    Storage::fake('local');

    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($sha->id);

    /** @var ReportRegistryContract $registry */
    $registry = app(ReportRegistryContract::class);
    $registry->register(sampleSalesMarginReport());

    // Owner/General Manager has reporting.reports.view, export, view_cost, and global (null) branch access
    $owner = User::factory()->create();
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Quality and Safety Officer has reporting.reports.view on SHA only, NO view_cost, NO global consolidated
    $qso = User::factory()->create();
    $qsoRoleId = (int) DB::table('roles')->where('name', 'Quality and Safety Officer')->value('id');
    DB::table('role_assignments')->insert([
        'user_id' => $qso->id,
        'role_id' => $qsoRoleId,
        'branch_id' => $sha->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    /** @var ReportRunnerContract $runner */
    $runner = app(ReportRunnerContract::class);

    // 1. User without view_cost sees revenue, NOT cost or margin
    $qsoResult = $runner->run(
        'test.sales_margin',
        new ReportFilters(dateFrom: '2026-06-01', dateTo: '2026-06-30', branchId: $sha->id, sortBy: 'revenue', sortDir: 'asc'),
        $qso,
    );
    expect(array_map(static fn ($c) => $c->key, $qsoResult->columns))->toBe(['sku', 'revenue']);
    expect($qsoResult->rows[0]['sku'])->toBe('FANTA-300'); // sorted ascending by revenue (3000 < 5000)
    expect($qsoResult->rows[0])->not->toHaveKey('cost');
    expect($qsoResult->summary)->not->toHaveKey('margin');

    // 2. Branch-scoped user cannot run consolidated cross-branch report
    expect(fn () => $runner->run(
        'test.sales_margin',
        new ReportFilters(dateFrom: '2026-06-01', dateTo: '2026-06-30', consolidated: true),
        $qso,
    ))->toThrow(AuthorizationException::class);

    // 3. Owner can run consolidated report and sees cost & margin columns
    $ownerResult = $runner->run(
        'test.sales_margin',
        new ReportFilters(dateFrom: '2026-06-01', dateTo: '2026-06-30', consolidated: true, sortBy: 'revenue', sortDir: 'desc'),
        $owner,
    );
    expect($ownerResult->consolidated)->toBeTrue();
    expect(array_map(static fn ($c) => $c->key, $ownerResult->columns))->toBe(['sku', 'revenue', 'cost', 'margin']);
    expect($ownerResult->rows[0]['sku'])->toBe('COKE-300');
    expect($ownerResult->summary['margin'])->toBe('2400.00');

    // 4. Synchronous Excel & PDF exports
    $xlsxResp = $runner->requestExport('test.sales_margin', new ReportFilters(dateFrom: '2026-06-01', dateTo: '2026-06-30', branchId: $sha->id), 'xlsx', $owner, 'local');
    expect($xlsxResp['queued'])->toBeFalse();
    expect($xlsxResp['path'])->not->toBeNull();
    Storage::disk('local')->assertExists((string) $xlsxResp['path']);

    $pdfResp = $runner->requestExport('test.sales_margin', new ReportFilters(dateFrom: '2026-06-01', dateTo: '2026-06-30', branchId: $sha->id), 'pdf', $owner, 'local');
    expect($pdfResp['queued'])->toBeFalse();
    expect($pdfResp['path'])->not->toBeNull();
    Storage::disk('local')->assertExists((string) $pdfResp['path']);

    // 5. Heavy report (> 93 days) queues GenerateHeavyReportJob
    Queue::fake();
    $heavyResp = $runner->requestExport(
        'test.sales_margin',
        new ReportFilters(dateFrom: '2026-01-01', dateTo: '2026-12-31', branchId: $sha->id),
        'xlsx',
        $owner,
        'local',
    );
    expect($heavyResp['queued'])->toBeTrue();
    Queue::assertPushed(GenerateHeavyReportJob::class);

    // 6. Generic Filament ReportViewerPage renders registered reports
    $this->actingAs($owner);
    expect(ReportViewerPage::canAccess())->toBeTrue();
    $page = new ReportViewerPage;
    $page->reportKey = 'test.sales_margin';
    $page->dateFrom = '2026-06-01';
    $page->dateTo = '2026-06-30';
    $pageResult = $page->getResultProperty();
    expect($pageResult)->not->toBeNull();
    expect($pageResult?->rows)->toHaveCount(2);
});
