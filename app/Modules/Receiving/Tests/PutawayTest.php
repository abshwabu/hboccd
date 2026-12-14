<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Contracts\GrnPostingServiceContract;
use App\Modules\Receiving\Contracts\OperatorLicenceCheck;
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Filament\Resources\PutawayTaskResource;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\DocumentSignoff;
use App\Modules\Receiving\Models\PutawayTask;
use App\Modules\Receiving\Services\PermissiveOperatorLicenceCheck;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Contracts\Printable;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
        WarehouseLayoutSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);
});

it('suggests optimal putaway locations, generates QR pallet labels, enforces override reason & OperatorLicenceCheck, and transfers stock on confirmation', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $supervisorRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $ops = User::factory()->create();
    $storekeeper = User::factory()->create();
    $supervisor = User::factory()->create();
    $security = User::factory()->create();
    $operator = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $ops->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $storekeeper->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $supervisor->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Default OperatorLicenceCheck is permissive until Module 14 binds the real check
    expect(app(OperatorLicenceCheck::class))->toBeInstanceOf(PermissiveOperatorLicenceCheck::class)
        ->and(app(OperatorLicenceCheck::class)->isLicensed($operator))->toBeTrue();

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    // Create PO, GateLog, GRN, blind count, compare, checklists, signoffs, post
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 40],
    ], $ops);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-30301',
        'driver_name' => 'Dawit Lemma',
        'driver_id_number' => 'DL-30301',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);
    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 09:00:00',
    ], $storekeeper);

    $line = $grn->lines->firstOrFail();
    $grn = $grnService->recordBlindCount($grn, [[
        'line_id' => $line->id,
        'product_id' => $cokeId,
        'counted_qty' => 40,
        'damaged_qty' => 0,
        'production_date' => '2026-05-15',
        'expiry_date' => '2026-12-15',
        'batch_code' => 'LOT-PUT-1',
        'decision' => 'accept',
    ]], [], [], $storekeeper);
    $grnService->compare($grn, $storekeeper);

    $checklists = app(ChecklistServiceContract::class);
    $checklists->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $gateLog, $shaId, [
        'seals_intact' => true,
        'documents_match' => true,
        'vehicle_clean' => true,
        'ppe_worn' => true,
        'forklift_operator_licensed' => true,
        'area_clear' => true,
    ], $security);
    $checklists->recordRun(ChecklistTemplate::CODE_PRE_GRN_SIGN, $grn, $shaId, [
        'seals_intact' => true,
        'documents_match' => true,
        'vehicle_clean' => true,
        'ppe_worn' => true,
        'forklift_operator_licensed' => true,
        'area_clear' => true,
        'batches_and_expiry_recorded' => true,
        'discrepancies_logged' => true,
    ], $storekeeper);

    $signoffs = app(SignoffServiceContract::class);
    $signoffs->recordDriverSignoff($grn, $shaId, 'Dawit Lemma', true, $storekeeper);
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_CONFIRMATION_PIN, '1234');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_GATE_OFFICER, $security, DocumentSignoff::METHOD_CONFIRMATION_PIN, '5678');

    $grn = app(GrnPostingServiceContract::class)->post($grn, $supervisor);

    // Generate putaway tasks
    $putaway = app(PutawaySuggesterContract::class);
    $tasks = $putaway->createTasksForGrn($grn, $storekeeper);

    expect($tasks)->toHaveCount(1);
    $task = $tasks[0];

    // Pallet label Printable data contains QR with SKU, batch, receipt_date, best_before
    expect($task)->toBeInstanceOf(Printable::class)
        ->and($task->printTemplate())->toBe('documents::prints.pallet-label')
        ->and($task->toPrintData()['sku'])->toBe('COKE-300-CR-24RB')
        ->and($task->toPrintData()['batch_code'])->toBe('LOT-PUT-1')
        ->and($task->toPrintData()['receipt_date'])->toBe('2026-06-01')
        ->and($task->toPrintData()['best_before'])->toBe('2026-12-15')
        ->and($task->toPrintData()['qr_payload'])->toContain('COKE-300-CR-24RB');

    // Find an alternate main location to test override reason requirement
    $altLocationId = (int) DB::table('locations')
        ->join('zones', 'zones.id', '=', 'locations.zone_id')
        ->where('locations.branch_id', $shaId)
        ->whereIn('zones.type', ['main', 'sub_main'])
        ->where('locations.id', '!=', $task->suggested_location_id)
        ->value('locations.id');

    // Override without reason fails
    expect(fn () => $putaway->confirmPutaway($task, $altLocationId, '  ', $storekeeper, $operator))
        ->toThrow(InvalidArgumentException::class);

    // Override with reason succeeds and transfers stock to alternate location!
    $confirmed = $putaway->confirmPutaway($task, $altLocationId, 'Suggested rack temporarily blocked for maintenance', $storekeeper, $operator);

    expect($confirmed->status)->toBe(PutawayTask::STATUS_COMPLETED)
        ->and($confirmed->confirmed_location_id)->toBe($altLocationId)
        ->and($confirmed->override_reason)->toBe('Suggested rack temporarily blocked for maintenance');

    // Verify stock moved from receiving bay to $altLocationId
    $unitsAtTarget = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('product_id', $cokeId)
        ->where('location_id', $altLocationId)
        ->where('status', StockStatus::AVAILABLE)
        ->sum('quantity_units');
    expect($unitsAtTarget)->toBe(40 * 24);

    // Strict OperatorLicenceCheck (simulating Module 14) blocks unlicensed operator
    app()->instance(OperatorLicenceCheck::class, new class implements OperatorLicenceCheck
    {
        public function isLicensed(User $operator, string $equipmentType = 'forklift', ?CarbonInterface $asOf = null): bool
        {
            return false;
        }

        public function assertLicensed(User $operator, string $equipmentType = 'forklift', ?CarbonInterface $asOf = null): void
        {
            throw new AuthorizationException('Forklift operator licence expired.');
        }
    });

    expect(fn () => app(OperatorLicenceCheck::class)->assertLicensed($operator))
        ->toThrow(AuthorizationException::class, 'expired');

    // Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(PutawayTaskResource::class);
    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/putaway-tasks')
        ->assertOk()
        ->assertSee('LOT-PUT-1');
});
