<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\ExciseClassSeeder;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Migration\Filament\Pages\ImportsPage;
use App\Modules\Migration\Models\ImportRun;
use App\Modules\Parties\Models\ReasonCode;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        ExciseClassSeeder::class,
    ]);
});

function writeTempCsv(array $headers, array $rows): string
{
    $path = sys_get_temp_dir().'/hboccd_import_test_'.uniqid().'.csv';
    $handle = fopen($path, 'w');
    assert($handle !== false);
    fputcsv($handle, $headers);
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    return $path;
}

it('registers all 9 core importers and generates CSV and XLSX templates for each', function (): void {
    $registry = app(ImportRegistryContract::class);
    $runner = app(ImportRunnerContract::class);

    $expectedTypes = [
        'catalog.products',
        'catalog.price_components',
        'catalog.price_lists',
        'catalog.returnables',
        'parties.customers',
        'parties.suppliers',
        'parties.banks_accounts',
        'parties.routes',
        'parties.reason_codes',
    ];

    foreach ($expectedTypes as $type) {
        expect($registry->has($type))->toBeTrue();

        $csv = $runner->exportTemplateCsv($type);
        expect($csv)->not->toBeEmpty();

        $xlsxPath = $runner->exportTemplateXlsx($type);
        expect(is_file($xlsxPath))->toBeTrue();
        @unlink($xlsxPath);
    }
});

it('runs dry run without modifying business tables and flags blank status/weight, Coke Zero 682.04 vs 613.04 price mismatch, and missing empty-case SKU', function (): void {
    $runner = app(ImportRunnerContract::class);
    $user = User::factory()->create();

    $csvPath = writeTempCsv(
        ['code', 'name', 'brand', 'category', 'category_type', 'pack_size', 'units_per_case', 'uom', 'weight_kg', 'is_returnable', 'excise_class', 'shelf_life_days', 'min_remaining_shelf_life_days', 'status', 'barcode', 'bottler_unit_price', 'service_charge_per_case', 'master_price', 'empty_case_code'],
        [
            ['COKEZERO-300-CR-24RB', 'Coca-Cola Zero 300ml CR 24RB', 'Coca-Cola', 'Full Goods', 'full_goods', '300ml', '24', 'case', '', '1', 'SOFT_DRINK', '270', '30', '', '', '434.4348', '70.00', '682.04', 'EMP-MISSING-999'],
        ],
    );

    $run = $runner->dryRun('catalog.products', $csvPath, $user);
    @unlink($csvPath);

    // Dry run must NOT insert any products
    expect(DB::table('products')->count())->toBe(0)
        ->and($run->mode)->toBe(ImportRun::MODE_DRY_RUN)
        ->and($run->status)->toBe(ImportRun::STATUS_VALIDATED)
        ->and($run->total_rows)->toBe(1)
        ->and($run->ok_rows)->toBe(1)
        ->and($run->error_rows)->toBe(0);

    $messages = $run->errors()->pluck('message')->implode("\n");
    expect($messages)->toContain('blank status')
        ->toContain('blank weight_kg')
        ->toContain('682.04')
        ->toContain('613.04')
        ->toContain('EMP-MISSING-999');

    $errorCsv = $runner->exportErrorsCsv($run);
    expect($errorCsv)->toContain('row_number,severity,column,message,raw_json')
        ->toContain('682.04');
});

it('commits imports idempotently and reconciles totals on re-run', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $user = User::factory()->create();
    $runner = app(ImportRunnerContract::class);

    $csvPath = writeTempCsv(
        ['code', 'name', 'type', 'id_number', 'license_no', 'phone', 'address', 'route_code', 'status', 'price_tier_code', 'credit_limit', 'terms_days', 'notes'],
        [
            ['IMP-CUST-01', 'Imported Mart 1', 'account', 'ID-1', 'LIC-1', '+251911111111', 'Main St', '', 'active', '', '25000.00', '14', ''],
            ['IMP-CUST-02', 'Imported Mart 2', 'account', 'ID-2', 'LIC-2', '+251922222222', 'Market Rd', '', 'active', '', '75000.00', '30', ''],
        ],
    );

    $run1 = $runner->commit('parties.customers', $csvPath, $user, $shaId);
    expect($run1->status)->toBe(ImportRun::STATUS_COMPLETED)
        ->and($run1->ok_rows)->toBe(2)
        ->and($run1->error_rows)->toBe(0)
        ->and($run1->summary['reconciliation']['source_credit_limit_total'] ?? null)->toBe('100000.00')
        ->and($run1->summary['reconciliation']['imported_credit_limit_total'] ?? null)->toBe('100000.00');

    // Re-running the same file is safe and creates zero duplicates
    $run2 = $runner->commit('parties.customers', $csvPath, $user, $shaId);
    @unlink($csvPath);

    expect($run2->status)->toBe(ImportRun::STATUS_COMPLETED)
        ->and(DB::table('customers')->whereIn('code', ['IMP-CUST-01', 'IMP-CUST-02'])->count())->toBe(2);
});

it('rolls back only the failing chunk inside a transaction and reports it', function (): void {
    $registry = app(ImportRegistryContract::class);
    $runner = app(ImportRunnerContract::class);
    $user = User::factory()->create();

    $registry->register(new class extends ImportDefinition
    {
        public function type(): string
        {
            return 'test.chunk_rollback';
        }

        public function label(): string
        {
            return 'Test Chunk Rollback';
        }

        public function headers(): array
        {
            return ['code', 'label'];
        }

        public function sampleRow(): array
        {
            return ['code' => 'R1', 'label' => 'Row 1'];
        }

        public function rules(): array
        {
            return ['code' => ['required'], 'label' => ['required']];
        }

        public function naturalKey(array $row): string
        {
            return (string) ($row['code'] ?? '');
        }

        public function chunkSize(): int
        {
            return 2;
        }

        public function rowToModel(array $row, ImportContext $context): Model
        {
            if (($row['code'] ?? '') === 'BOOM') {
                throw new RuntimeException('Simulated failure on row 4');
            }

            return ReasonCode::query()->updateOrCreate(
                ['type' => 'loss', 'code' => (string) $row['code']],
                ['label' => (string) $row['label'], 'is_active' => true],
            );
        }
    });

    $csvPath = writeTempCsv(
        ['code', 'label'],
        [
            ['CHK1', 'Chunk 1 Row 1'],
            ['CHK2', 'Chunk 1 Row 2'],
            ['CHK3', 'Chunk 2 Row 1 (rolled back)'],
            ['BOOM', 'Chunk 2 Row 2 (throws)'],
        ],
    );

    $run = $runner->commit('test.chunk_rollback', $csvPath, $user);
    @unlink($csvPath);

    expect($run->status)->toBe(ImportRun::STATUS_COMPLETED_WITH_ERRORS)
        ->and($run->ok_rows)->toBe(2)
        ->and($run->error_rows)->toBe(2)
        ->and(DB::table('reason_codes')->where('code', 'CHK1')->exists())->toBeTrue()
        ->and(DB::table('reason_codes')->where('code', 'CHK2')->exists())->toBeTrue()
        ->and(DB::table('reason_codes')->where('code', 'CHK3')->exists())->toBeFalse()
        ->and($run->errors()->first()?->message)->toContain('Chunk rolled back');
});

it('discovers ImportsPage and serves template and error CSV downloads', function (): void {
    $panel = Filament::getPanel('admin');
    expect($panel->getPages())->toContain(ImportsPage::class);

    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $owner = User::factory()->create();
    DB::table('role_assignments')->insert([
        'user_id' => $owner->id,
        'role_id' => $ownerRoleId,
        'branch_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get('/admin/imports')
        ->assertOk()
        ->assertSee('Run Excel / CSV Import');

    $this->actingAs($owner)
        ->get('/admin/imports/templates/catalog.products?format=csv')
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
});
