<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Contracts\GrnPostingServiceContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Events\GoodsReceiptPosted;
use App\Modules\Receiving\Jobs\NotifyOverdueGrnsJob;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\DocumentSignoff;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Services\ReceivingGoodsReceivedLookup;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Contracts\Printable;
use App\Support\Exceptions\ImmutableDocumentException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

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

it('enforces checklists, sign-offs, SoD (PO preparer & Finance), posts available + quarantine stock, updates PO, binds real GoodsReceivedLookup, and alerts overdue GRNs', function (): void {
    Storage::fake('local');
    Event::fake([GoodsReceiptPosted::class]);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $salesRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');
    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $supervisorRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $poPreparer = User::factory()->create();
    $poChecker = User::factory()->create();
    $storekeeper = User::factory()->create(['password' => Hash::make('store-secret')]);
    $supervisor = User::factory()->create(['password' => Hash::make('sup-secret')]);
    $security = User::factory()->create();
    $finance = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $poPreparer->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $poChecker->id, 'role_id' => $salesRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $storekeeper->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $supervisor->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $finance->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    app(SettingsContract::class)->set('tolerance_receiving', '1', $shaId, '2026-01-01', $gm->id);
    app(SettingsContract::class)->set('grn_post_deadline_hours', '4', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    // Create, check, approve, send, confirm PO (100 Coke + 50 Fanta)
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
        ['product_id' => $fantaId, 'qty_cases' => 50],
    ], $poPreparer);
    $poService = app(PurchaseOrderServiceContract::class);
    $po = $poService->check($po, $poChecker);
    $po = $poService->approve($po, $gm);
    $po = $poService->markSent($po, $poPreparer);
    $po = $poService->recordBottlerConfirmation($po, [], '2026-06-01', $poPreparer);

    // Gate log arrival & admission
    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-55210',
        'driver_name' => 'Tadesse Alemu',
        'driver_id_number' => 'DL-55210',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);

    // SoD Rule 2: PO preparer cannot create its GRN!
    expect(fn () => $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 08:00:00',
    ], $poPreparer))->toThrow(Exception::class, 'SoD Rule 2');

    // Storekeeper creates draft GRN
    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 08:00:00',
    ], $storekeeper);

    // Overdue GRN job: quiet at 10:00 (2h elapsed < 4h), fires at 13:00 (5h elapsed >= 4h)
    (new NotifyOverdueGrnsJob('2026-06-01 10:00:00'))
        ->handle(app(NotificationServiceContract::class), app(SettingsContract::class));
    expect(DB::table('notifications')->where('notifiable_id', $supervisor->id)->count())->toBe(0);

    (new NotifyOverdueGrnsJob('2026-06-01 13:00:00'))
        ->handle(app(NotificationServiceContract::class), app(SettingsContract::class));
    expect(DB::table('notifications')->where('notifiable_id', $supervisor->id)->count())->toBe(1);

    // Record blind count: 98 Coke (2 damaged -> 96 accepted + 2 quarantine), 50 Fanta (quarantined with photo -> 0 accepted + 50 quarantine)
    $cokeLine = $grn->lines->firstWhere('product_id', $cokeId);
    $fantaLine = $grn->lines->firstWhere('product_id', $fantaId);
    $grnService->attachLinePhoto($fantaLine, UploadedFile::fake()->image('fanta-hold.jpg', 320, 240), $storekeeper);

    $grn = $grnService->recordBlindCount($grn, [
        [
            'line_id' => $cokeLine->id,
            'product_id' => $cokeId,
            'counted_qty' => 98,
            'damaged_qty' => 2,
            'production_date' => '2026-05-15',
            'expiry_date' => '2026-12-15',
            'batch_code' => 'LOT-COKE-99',
            'quality_issue' => 'broken',
            'decision' => 'accept',
        ],
        [
            'line_id' => $fantaLine->id,
            'product_id' => $fantaId,
            'counted_qty' => 50,
            'damaged_qty' => 0,
            'production_date' => '2026-05-15',
            'expiry_date' => '2026-12-15',
            'batch_code' => 'LOT-FANTA-99',
            'quality_issue' => 'label',
            'decision' => 'quarantine',
        ],
    ], [], [], $storekeeper);

    $grnService->compare($grn, $storekeeper);
    $grn->refresh();
    expect($grn->requires_supervisor_signoff)->toBeTrue();

    $posting = app(GrnPostingServiceContract::class);

    // Finance cannot post a GRN!
    expect(fn () => $posting->post($grn, $finance))
        ->toThrow(AuthorizationException::class, 'Finance/Accountant');

    // Cannot post before checklists are complete
    expect(fn () => $posting->post($grn, $supervisor))
        ->toThrow(DomainException::class, 'Gate Pre-Offload Checklist');

    // Complete BOTH checklists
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

    // Cannot post before sign-offs are recorded
    expect(fn () => $posting->post($grn, $supervisor))
        ->toThrow(DomainException::class, 'Missing: driver, storekeeper, gate_officer, supervisor');

    // Record all 4 sign-offs (test password_reentry failure first!)
    $signoffs = app(SignoffServiceContract::class);
    expect(fn () => $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_PASSWORD_REENTRY, 'wrong-pass'))
        ->toThrow(AuthorizationException::class);

    $signoffs->recordDriverSignoff($grn, $shaId, 'Tadesse Alemu', true, $storekeeper);
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_PASSWORD_REENTRY, 'store-secret');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_GATE_OFFICER, $security, DocumentSignoff::METHOD_CONFIRMATION_PIN, '4829');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_SUPERVISOR, $supervisor, DocumentSignoff::METHOD_PASSWORD_REENTRY, 'sup-secret');

    expect($grn->refresh()->status)->toBe(GoodsReceipt::STATUS_SIGNED);

    // Post GRN -> creates batches, writes AVAILABLE + QUARANTINE stock, updates PO, dispatches GoodsReceiptPosted
    $grn = $posting->post($grn, $supervisor);

    expect($grn->status)->toBe(GoodsReceipt::STATUS_POSTED)
        ->and($grn->posted_at)->not->toBeNull()
        ->and($grn)->toBeInstanceOf(Printable::class)
        ->and($grn->printTemplate())->toBe('documents::prints.goods-receipt');

    Event::assertDispatched(GoodsReceiptPosted::class);

    // Posted GRN is immutable
    expect(fn () => $grn->update(['notes' => 'tamper']))->toThrow(ImmutableDocumentException::class);

    // Stock balances: 96 Coke cases * 24 = 2304 units AVAILABLE; 2 Coke cases * 24 = 48 units QUARANTINE; 50 Fanta cases * 24 = 1200 units QUARANTINE
    $cokeAvail = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('product_id', $cokeId)
        ->where('status', StockStatus::AVAILABLE)
        ->sum('quantity_units');
    $cokeQuar = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('product_id', $cokeId)
        ->where('status', StockStatus::QUARANTINE)
        ->sum('quantity_units');
    $fantaQuar = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('product_id', $fantaId)
        ->where('status', StockStatus::QUARANTINE)
        ->sum('quantity_units');

    expect($cokeAvail)->toBe(96 * 24)
        ->and($cokeQuar)->toBe(2 * 24)
        ->and($fantaQuar)->toBe(50 * 24);

    // PO status advanced to partly_received (96 of 150 total cases accepted)
    expect(DB::table('purchase_orders')->where('id', $po->id)->value('status'))->toBe('partly_received');

    // GoodsReceivedLookup is bound to real ReceivingGoodsReceivedLookup and exposes accepted quantities!
    $lookup = app(GoodsReceivedLookup::class);
    expect($lookup)->toBeInstanceOf(ReceivingGoodsReceivedLookup::class)
        ->and($lookup->acceptedQuantities($po->id))->toBe([$cokeId => 96, $fantaId => 0]);
});
