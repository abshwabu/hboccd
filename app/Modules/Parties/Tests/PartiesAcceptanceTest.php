<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\ExciseClassSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Migration\Contracts\ImportDefinition;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\DTOs\ImportContext;
use App\Modules\Parties\Contracts\CustomerAccountServiceContract;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\AuthorisedCollector;
use App\Modules\Parties\Models\Bank;
use App\Modules\Parties\Models\BankAccount;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\ReasonCode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        ExciseClassSeeder::class,
        PartiesReferenceSeeder::class,
    ]);
});

/**
 * @param  list<string>  $headers
 * @param  list<list<scalar|null>>  $rows
 */
function writeTempXlsx(array $headers, array $rows): string
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    foreach ($headers as $colIndex => $header) {
        $col = Coordinate::stringFromColumnIndex($colIndex + 1);
        $sheet->setCellValue("{$col}1", $header);
    }

    foreach ($rows as $rowIndex => $row) {
        $excelRow = $rowIndex + 2;
        foreach ($row as $colIndex => $value) {
            $col = Coordinate::stringFromColumnIndex($colIndex + 1);
            $sheet->setCellValue("{$col}{$excelRow}", $value ?? '');
        }
    }

    $path = sys_get_temp_dir().'/hboccd_acceptance_'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

it('enforces customer lifecycle: pending customer cannot be invoiced and activation requires a different user than proposer', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
    $proposer = User::factory()->create();
    $activator = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $proposer->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $activator->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->actingAs($proposer);

    $customer = Customer::query()->create([
        'code' => 'CUST-LIFE-01',
        'name' => 'Lifecycle Mart',
        'type' => Customer::TYPE_ACCOUNT,
    ]);

    $service = app(CustomerAccountServiceContract::class);

    // Pending customer cannot be invoiced (contract for Module 09)
    expect($customer->isPending())->toBeTrue()
        ->and($customer->created_by)->toBe($proposer->id)
        ->and($service->canBeInvoiced($customer))->toBeFalse()
        ->and(fn () => $service->assertCanBeInvoiced($customer))->toThrow(DomainException::class);

    // Same user who proposed/created the customer cannot activate it
    expect(fn () => $service->activateAccount($customer, $proposer, '40000.00', 14))
        ->toThrow(AuthorizationException::class);

    // Distinct manager activates it -> now invoiceable
    $service->activateAccount($customer, $activator, '40000.00', 14);
    $customer->refresh();

    expect($service->canBeInvoiced($customer))->toBeTrue();
    $service->assertCanBeInvoiced($customer);
});

it('validates 100 Excel rows (95 valid, 5 invalid): dry run reports 5 errors and writes nothing, commit writes 95, re-import is idempotent', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $user = User::factory()->create();
    $runner = app(ImportRunnerContract::class);

    $headers = ['code', 'name', 'type', 'id_number', 'license_no', 'phone', 'address', 'route_code', 'status', 'price_tier_code', 'credit_limit', 'terms_days', 'notes'];
    $rows = [];

    for ($i = 1; $i <= 95; $i++) {
        $rows[] = [
            sprintf('BULK-%03d', $i),
            "Bulk Customer {$i}",
            'account',
            "ID-{$i}",
            "LIC-{$i}",
            '+251911000000',
            'Shashemene',
            '',
            'active',
            '',
            '10000.00',
            14,
            '',
        ];
    }

    // 5 invalid rows (invalid type = walk_in, which fails the in:account,other_party rule)
    for ($i = 96; $i <= 100; $i++) {
        $rows[] = [
            sprintf('BAD-%03d', $i),
            "Invalid Row {$i}",
            'walk_in',
            '',
            '',
            '',
            '',
            '',
            'active',
            '',
            '0.00',
            0,
            '',
        ];
    }

    $xlsxPath = writeTempXlsx($headers, $rows);

    // 1. Dry run reports exactly 5 errors and writes nothing
    $dryRun = $runner->dryRun('parties.customers', $xlsxPath, $user, $shaId);
    expect($dryRun->total_rows)->toBe(100)
        ->and($dryRun->ok_rows)->toBe(95)
        ->and($dryRun->error_rows)->toBe(5)
        ->and($dryRun->errors()->count())->toBe(5)
        ->and(DB::table('customers')->count())->toBe(0);

    // 2. Commit writes exactly 95 valid customers
    $commitRun = $runner->commit('parties.customers', $xlsxPath, $user, $shaId);
    expect($commitRun->total_rows)->toBe(100)
        ->and($commitRun->ok_rows)->toBe(95)
        ->and($commitRun->error_rows)->toBe(5)
        ->and(DB::table('customers')->count())->toBe(95);

    // 3. Re-import of exact same file is idempotent (still 95 rows)
    $rerun = $runner->commit('parties.customers', $xlsxPath, $user, $shaId);
    @unlink($xlsxPath);

    expect($rerun->ok_rows)->toBe(95)
        ->and($rerun->error_rows)->toBe(5)
        ->and(DB::table('customers')->count())->toBe(95);
});

it('catches Coke Zero 682.04 vs 613.04 price mismatch and blank-status SKU from an Excel file', function (): void {
    $user = User::factory()->create();
    $runner = app(ImportRunnerContract::class);

    $headers = [
        'code', 'name', 'brand', 'category', 'category_type', 'pack_size',
        'units_per_case', 'uom', 'weight_kg', 'is_returnable', 'excise_class',
        'shelf_life_days', 'min_remaining_shelf_life_days', 'status', 'barcode',
        'bottler_unit_price', 'service_charge_per_case', 'master_price', 'empty_case_code',
    ];

    $xlsxPath = writeTempXlsx($headers, [
        ['COKEZERO-300-CR-24RB', 'Coca-Cola Zero 300ml CR 24RB', 'Coca-Cola', 'Full Goods', 'full_goods', '300ml', 24, 'case', '14.500', '1', 'SOFT_DRINK', 270, 30, '', '', '434.4348', '70.00', '682.04', ''],
    ]);

    $run = $runner->dryRun('catalog.products', $xlsxPath, $user);
    @unlink($xlsxPath);

    $messages = $run->errors()->pluck('message')->implode("\n");
    expect($messages)->toContain('682.04')
        ->and($messages)->toContain('613.04')
        ->and($messages)->toContain('blank status');
});

it('enforces branch isolation for customers and bank accounts and returns only active collectors', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    $branchContext = app(BranchContextContract::class);
    $cbo = Bank::query()->where('code', 'CBO')->firstOrFail();

    $branchContext->setBranch($shaId);
    $shaCustomer = Customer::query()->create([
        'code' => 'ISO-SHA-01',
        'name' => 'Shashemene Distributor Client',
    ]);
    BankAccount::query()->create([
        'bank_id' => $cbo->id,
        'account_name' => 'SHA Collection',
        'account_no' => 'SHA-ACC-001',
        'type' => BankAccount::TYPE_COLLECTION,
    ]);

    AuthorisedCollector::query()->create([
        'customer_id' => $shaCustomer->id,
        'name' => 'Active Collector',
        'id_number' => 'ACT-01',
        'is_active' => true,
    ]);
    AuthorisedCollector::query()->create([
        'customer_id' => $shaCustomer->id,
        'name' => 'Inactive Collector',
        'id_number' => 'INACT-02',
        'is_active' => false,
    ]);

    $activeCollectors = app(CustomerAccountServiceContract::class)->activeCollectors($shaCustomer);
    expect($activeCollectors)->toHaveCount(1)
        ->and($activeCollectors->first()?->name)->toBe('Active Collector');

    // Switch to Kofele -> Shashemene customer & bank account are completely isolated
    $branchContext->setBranch($kofId);
    expect(Customer::query()->where('code', 'ISO-SHA-01')->count())->toBe(0)
        ->and(BankAccount::query()->where('account_no', 'SHA-ACC-001')->count())->toBe(0);
});

it('allows later modules to register custom importers without modifying Parties or Migration', function (): void {
    $registry = app(ImportRegistryContract::class);
    $runner = app(ImportRunnerContract::class);

    $registry->register(new class extends ImportDefinition
    {
        public function type(): string
        {
            return 'warehouse.custom_demo';
        }

        public function label(): string
        {
            return 'Custom Module Importer';
        }

        public function headers(): array
        {
            return ['code', 'label'];
        }

        public function sampleRow(): array
        {
            return ['code' => 'EXT-1', 'label' => 'External Module Row'];
        }

        public function rules(): array
        {
            return ['code' => ['required'], 'label' => ['required']];
        }

        public function naturalKey(array $row): string
        {
            return (string) ($row['code'] ?? '');
        }

        public function rowToModel(array $row, ImportContext $context): Model
        {
            return ReasonCode::query()->updateOrCreate(
                ['type' => ReasonCode::TYPE_ADJUSTMENT, 'code' => (string) $row['code']],
                ['label' => (string) $row['label'], 'is_active' => true],
            );
        }
    });

    expect($registry->has('warehouse.custom_demo'))->toBeTrue();
    $templateXlsx = $runner->exportTemplateXlsx('warehouse.custom_demo');
    $run = $runner->commit('warehouse.custom_demo', $templateXlsx);
    @unlink($templateXlsx);

    expect($run->ok_rows)->toBe(1)
        ->and(ReasonCode::query()->where('code', 'EXT-1')->exists())->toBeTrue();
});
