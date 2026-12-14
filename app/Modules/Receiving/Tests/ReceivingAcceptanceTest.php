<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DeviationServiceContract;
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
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Events\GoodsReceiptPosted;
use App\Modules\Receiving\Jobs\NotifyOverdueGrnsJob;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\DocumentSignoff;
use App\Modules\Receiving\Models\GateLog;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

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

function makeReceivingActor(string $roleName, ?int $branchId): User
{
    $roleId = (int) DB::table('roles')->where('name', $roleName)->value('id');
    $user = User::factory()->create();

    DB::table('role_assignments')->insert([
        'user_id' => $user->id,
        'role_id' => $roleId,
        'branch_id' => $branchId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $user;
}

it('1. executes the full receiving acceptance workflow (Coke 1,650 / 6 damaged -> 1,644 avail + 6 quarantine + claim; Fanta 450 / 446 counted -> 446 avail + shortage claim of 4) with PO status, GoodsReceivedLookup, and putaway suggestions', function (): void {
    Event::fake([GoodsReceiptPosted::class]);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $poPreparer = makeReceivingActor('Operations Manager', $shaId);
    $poChecker = makeReceivingActor('Sales Manager', $shaId);
    $security = makeReceivingActor('Security Officer', $shaId);
    $storekeeper = makeReceivingActor('Storekeeper', $shaId);
    $supervisor = makeReceivingActor('Warehouse Manager/Supervisor', $shaId);
    $gm = makeReceivingActor('Owner/General Manager', null);

    app(SettingsContract::class)->set('tolerance_receiving', '2', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    // PO for 1,650 Coke + 450 Fanta
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 1650],
        ['product_id' => $fantaId, 'qty_cases' => 450],
    ], $poPreparer);
    $poService = app(PurchaseOrderServiceContract::class);
    $po = $poService->check($po, $poChecker);
    $po = $poService->approve($po, $gm);
    $po = $poService->markSent($po, $poPreparer);
    $po = $poService->recordBottlerConfirmation($po, [], '2026-06-01', $poPreparer);

    // 1. Truck arrives and is admitted at gate
    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-16500',
        'driver_name' => 'Kebede Girma',
        'driver_id_number' => 'DL-16500',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    // 2. Complete Gate Pre-Offload Checklist and start offloading
    $checklists = app(ChecklistServiceContract::class);
    $checklists->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $gateLog, $shaId, [
        'seals_intact' => true,
        'documents_match' => true,
        'vehicle_clean' => true,
        'ppe_worn' => true,
        'forklift_operator_licensed' => true,
        'area_clear' => true,
    ], $security);
    $gateLog = $gateService->startOffloading($gateLog, $security);
    expect($gateLog->status)->toBe(GateLog::STATUS_OFFLOADING);

    // 3. Create draft GRN and record blind count (Coke 1,650 with 6 damaged; Fanta 446 with 0 damaged)
    $grnService = app(GoodsReceiptServiceContract::class);
    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 09:00:00',
    ], $storekeeper);

    $cokeLine = $grn->lines->firstWhere('product_id', $cokeId);
    $fantaLine = $grn->lines->firstWhere('product_id', $fantaId);

    $grn = $grnService->recordBlindCount($grn, [
        [
            'line_id' => $cokeLine->id,
            'product_id' => $cokeId,
            'counted_qty' => 1650,
            'damaged_qty' => 6,
            'production_date' => '2026-05-15',
            'expiry_date' => '2026-12-15',
            'batch_code' => 'LOT-C-1650',
            'quality_issue' => 'broken',
            'decision' => 'accept',
        ],
        [
            'line_id' => $fantaLine->id,
            'product_id' => $fantaId,
            'counted_qty' => 446,
            'damaged_qty' => 0,
            'production_date' => '2026-05-15',
            'expiry_date' => '2026-12-15',
            'batch_code' => 'LOT-F-446',
            'decision' => 'accept',
        ],
    ], [
        ['type' => 'empty_cases', 'qty' => 2100],
    ], [
        ['type' => 'empty_cases', 'qty' => 2000],
    ], $storekeeper);

    // 4. Compare -> verifies exact figures and auto-creates 2 claims (6 damaged Coke + 4 shortage Fanta)
    $comparison = $grnService->compare($grn, $storekeeper);
    expect($comparison['claims_created'])->toHaveCount(2)
        ->and($comparison['requires_supervisor_signoff'])->toBeTrue();

    $cokeClaim = DB::table('claims')->where('grn_id', $grn->id)->where('product_id', $cokeId)->first();
    $fantaClaim = DB::table('claims')->where('grn_id', $grn->id)->where('product_id', $fantaId)->first();
    expect($cokeClaim)->not->toBeNull()
        ->and((int) $cokeClaim->qty_cases)->toBe(6)
        ->and($cokeClaim->claim_type)->toBe('damage')
        ->and($fantaClaim)->not->toBeNull()
        ->and((int) $fantaClaim->qty_cases)->toBe(4)
        ->and($fantaClaim->claim_type)->toBe('shortage');

    // 5. Pre-GRN-Sign checklist + all 4 sign-offs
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
    $signoffs->recordDriverSignoff($grn, $shaId, 'Kebede Girma', true, $storekeeper);
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_CONFIRMATION_PIN, '1111');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_GATE_OFFICER, $security, DocumentSignoff::METHOD_CONFIRMATION_PIN, '2222');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_SUPERVISOR, $supervisor, DocumentSignoff::METHOD_CONFIRMATION_PIN, '3333');

    // 6. Post GRN -> stock, PO status, GoodsReceivedLookup, and putaway suggestions all follow!
    $grn = app(GrnPostingServiceContract::class)->post($grn->refresh(), $supervisor);
    expect($grn->status)->toBe(GoodsReceipt::STATUS_POSTED);
    Event::assertDispatched(GoodsReceiptPosted::class);

    // Stock ledger & balances match exact accepted (1,644 Coke, 446 Fanta) and quarantine (6 Coke)
    $cokeAvail = (int) DB::table('stock_ledger')
        ->where('branch_id', $shaId)
        ->where('product_id', $cokeId)
        ->where('status', StockStatus::AVAILABLE)
        ->sum('qty_delta_units');
    $cokeQuar = (int) DB::table('stock_ledger')
        ->where('branch_id', $shaId)
        ->where('product_id', $cokeId)
        ->where('status', StockStatus::QUARANTINE)
        ->sum('qty_delta_units');
    $fantaAvail = (int) DB::table('stock_ledger')
        ->where('branch_id', $shaId)
        ->where('product_id', $fantaId)
        ->where('status', StockStatus::AVAILABLE)
        ->sum('qty_delta_units');

    expect($cokeAvail)->toBe(1644 * 24)
        ->and($cokeQuar)->toBe(6 * 24)
        ->and($fantaAvail)->toBe(446 * 24);

    // PO status updated & real GoodsReceivedLookup returns exact accepted cases
    expect(DB::table('purchase_orders')->where('id', $po->id)->value('status'))->toBe('partly_received')
        ->and(app(GoodsReceivedLookup::class)->acceptedQuantities($po->id))->toBe([
            $cokeId => 1644,
            $fantaId => 446,
        ]);

    // Putaway suggestions generated for both accepted lines
    $tasks = app(PutawaySuggesterContract::class)->createTasksForGrn($grn, $storekeeper);
    expect($tasks)->toHaveCount(2);
});

it('2. enforces blind count (409 on comparison before counted_qty saved and no expected quantities leaked)', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $ops = makeReceivingActor('Operations Manager', $shaId);
    $security = makeReceivingActor('Security Officer', $shaId);
    $storekeeper = makeReceivingActor('Storekeeper', $shaId);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $ops);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-40901',
        'driver_name' => 'Blind Driver',
        'driver_id_number' => 'DL-409',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grn = app(GoodsReceiptServiceContract::class)->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
    ], $storekeeper);

    Sanctum::actingAs($storekeeper);

    // Blind-count endpoint omits ordered_qty & delivery_note_qty
    $blind = $this->getJson('/api/field/v1/goods-receipts/'.$grn->id.'/blind-count')->assertOk();
    expect(array_key_exists('ordered_qty', $blind->json('data.lines.0')))->toBeFalse()
        ->and(array_key_exists('delivery_note_qty', $blind->json('data.lines.0')))->toBeFalse();

    // Comparison endpoint returns 409 Conflict with no expected quantities payload
    $comp = $this->getJson('/api/field/v1/goods-receipts/'.$grn->id.'/comparison')->assertStatus(409);
    expect($comp->json('data'))->toBeNull();
});

it('3. blocks posting without complete checklists or sign-offs and blocks double-posting', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $ops = makeReceivingActor('Operations Manager', $shaId);
    $security = makeReceivingActor('Security Officer', $shaId);
    $storekeeper = makeReceivingActor('Storekeeper', $shaId);
    $supervisor = makeReceivingActor('Warehouse Manager/Supervisor', $shaId);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 20],
    ], $ops);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-50101',
        'driver_name' => 'Guard Driver',
        'driver_id_number' => 'DL-501',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);
    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
    ], $storekeeper);

    $line = $grn->lines->firstOrFail();
    $grn = $grnService->recordBlindCount($grn, [[
        'line_id' => $line->id,
        'product_id' => $cokeId,
        'counted_qty' => 20,
        'damaged_qty' => 0,
        'batch_code' => 'LOT-DBL-1',
        'expiry_date' => '2027-06-30',
        'decision' => 'accept',
    ]], [], [], $storekeeper);
    $grnService->compare($grn, $storekeeper);

    $posting = app(GrnPostingServiceContract::class);

    // Missing checklists -> fails
    expect(fn () => $posting->post($grn->refresh(), $supervisor))
        ->toThrow(DomainException::class, 'Gate Pre-Offload Checklist');

    $checklists = app(ChecklistServiceContract::class);
    $checklists->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $gateLog, $shaId, [
        'seals_intact' => true, 'documents_match' => true, 'vehicle_clean' => true,
        'ppe_worn' => true, 'forklift_operator_licensed' => true, 'area_clear' => true,
    ], $security);
    $checklists->recordRun(ChecklistTemplate::CODE_PRE_GRN_SIGN, $grn, $shaId, [
        'seals_intact' => true, 'documents_match' => true, 'vehicle_clean' => true,
        'ppe_worn' => true, 'forklift_operator_licensed' => true, 'area_clear' => true,
        'batches_and_expiry_recorded' => true, 'discrepancies_logged' => true,
    ], $storekeeper);

    // Missing sign-offs -> fails
    expect(fn () => $posting->post($grn->refresh(), $supervisor))
        ->toThrow(DomainException::class, 'Missing: driver, storekeeper, gate_officer');

    $signoffs = app(SignoffServiceContract::class);
    $signoffs->recordDriverSignoff($grn, $shaId, 'Guard Driver', true, $storekeeper);
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_CONFIRMATION_PIN, '1234');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_GATE_OFFICER, $security, DocumentSignoff::METHOD_CONFIRMATION_PIN, '5678');

    // First post succeeds
    $grn = $posting->post($grn->refresh(), $supervisor);
    expect($grn->status)->toBe(GoodsReceipt::STATUS_POSTED);

    // Posting twice fails
    expect(fn () => $posting->post($grn->refresh(), $supervisor))
        ->toThrow(DomainException::class);
});

it('4. flags short shelf-life line to quarantine and requires REC-05 photo for non-accept decisions', function (): void {
    Storage::fake('local');

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $ops = makeReceivingActor('Operations Manager', $shaId);
    $security = makeReceivingActor('Security Officer', $shaId);
    $storekeeper = makeReceivingActor('Storekeeper', $shaId);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    DB::table('products')->where('id', $cokeId)->update(['min_remaining_shelf_life_days' => 90]);

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 10],
    ], $ops);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-60101',
        'driver_name' => 'Shelf Driver',
        'driver_id_number' => 'DL-601',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);
    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 10:00:00',
    ], $storekeeper);

    $line = $grn->lines->firstOrFail();

    // Only 15 days remaining (< 90 min) -> forced to quarantine -> blocked without photo!
    expect(fn () => $grnService->recordBlindCount($grn, [[
        'line_id' => $line->id,
        'product_id' => $cokeId,
        'counted_qty' => 10,
        'expiry_date' => '2026-06-16',
        'batch_code' => 'LOT-SHORT-EXP',
        'decision' => 'accept',
    ]], [], [], $storekeeper))->toThrow(DomainException::class, 'REC-05');

    // Attach photo -> succeeds and defaults to quarantine
    $grnService->attachLinePhoto($line, UploadedFile::fake()->image('expiry-proof.jpg', 320, 240), $storekeeper);

    $grn = $grnService->recordBlindCount($grn, [[
        'line_id' => $line->id,
        'product_id' => $cokeId,
        'counted_qty' => 10,
        'expiry_date' => '2026-06-16',
        'batch_code' => 'LOT-SHORT-EXP',
        'decision' => 'accept',
    ]], [], [], $storekeeper);

    $savedLine = $grn->lines->firstOrFail();
    expect($savedLine->shelf_life_flagged)->toBeTrue()
        ->and($savedLine->decision)->toBe(GoodsReceiptLine::DECISION_QUARANTINE)
        ->and($savedLine->accepted_qty)->toBe(0);
});

it('5. rejects unordered GRN without GM-approved deviation and posts flagged unordered GRN with approval', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $security = makeReceivingActor('Security Officer', $shaId);
    $storekeeper = makeReceivingActor('Storekeeper', $shaId);
    $supervisor = makeReceivingActor('Warehouse Manager/Supervisor', $shaId);
    $gm = makeReceivingActor('Owner/General Manager', null);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-70101',
        'driver_name' => 'Unordered Driver',
        'driver_id_number' => 'DL-701',
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);

    // Without approved deviation -> rejected
    expect(fn () => $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'is_unordered' => true,
        'lines' => [['product_id' => $cokeId, 'delivery_note_qty' => 15]],
    ], $storekeeper))->toThrow(DomainException::class);

    // With GM-approved deviation -> creates, counts, compares, signs, posts, and stays flagged is_unordered = true
    $deviation = app(DeviationServiceContract::class)->request('unordered_receipt', 'Emergency direct bottler drop', $gateLog, $storekeeper);
    app(DeviationServiceContract::class)->approve($deviation, $gm);

    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'is_unordered' => true,
        'deviation_id' => $deviation->id,
        'lines' => [['product_id' => $cokeId, 'delivery_note_qty' => 15]],
    ], $storekeeper);

    $line = $grn->lines->firstOrFail();
    $grn = $grnService->recordBlindCount($grn, [[
        'line_id' => $line->id,
        'product_id' => $cokeId,
        'counted_qty' => 15,
        'batch_code' => 'LOT-UNORD-1',
        'expiry_date' => '2027-06-30',
        'decision' => 'accept',
    ]], [], [], $storekeeper);
    $grnService->compare($grn, $storekeeper);

    $checklists = app(ChecklistServiceContract::class);
    $checklists->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $gateLog, $shaId, [
        'seals_intact' => true, 'documents_match' => true, 'vehicle_clean' => true,
        'ppe_worn' => true, 'forklift_operator_licensed' => true, 'area_clear' => true,
    ], $security);
    $checklists->recordRun(ChecklistTemplate::CODE_PRE_GRN_SIGN, $grn, $shaId, [
        'seals_intact' => true, 'documents_match' => true, 'vehicle_clean' => true,
        'ppe_worn' => true, 'forklift_operator_licensed' => true, 'area_clear' => true,
        'batches_and_expiry_recorded' => true, 'discrepancies_logged' => true,
    ], $storekeeper);

    $signoffs = app(SignoffServiceContract::class);
    $signoffs->recordDriverSignoff($grn, $shaId, 'Unordered Driver', true, $storekeeper);
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_CONFIRMATION_PIN, '1234');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_GATE_OFFICER, $security, DocumentSignoff::METHOD_CONFIRMATION_PIN, '5678');

    $grn = app(GrnPostingServiceContract::class)->post($grn->refresh(), $supervisor);

    expect($grn->status)->toBe(GoodsReceipt::STATUS_POSTED)
        ->and($grn->is_unordered)->toBeTrue()
        ->and($grn->po_id)->toBeNull()
        ->and($grn->deviation_id)->toBe($deviation->id);
});

it('6. fires GRN overdue alert after 4 hours and enforces SoD (PO preparer cannot create GRN, Finance cannot post GRN)', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $poPreparer = makeReceivingActor('Operations Manager', $shaId);
    $security = makeReceivingActor('Security Officer', $shaId);
    $storekeeper = makeReceivingActor('Storekeeper', $shaId);
    $supervisor = makeReceivingActor('Warehouse Manager/Supervisor', $shaId);
    $finance = makeReceivingActor('Finance/Accountant', $shaId);
    $gm = makeReceivingActor('Owner/General Manager', null);

    app(SettingsContract::class)->set('grn_post_deadline_hours', '4', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 10],
    ], $poPreparer);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-80101',
        'driver_name' => 'SoD Driver',
        'driver_id_number' => 'DL-801',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);

    // SoD: PO preparer cannot create the GRN
    expect(fn () => $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 08:00:00',
    ], $poPreparer))->toThrow(Exception::class, 'SoD Rule 2');

    // Storekeeper creates GRN at 08:00
    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 08:00:00',
    ], $storekeeper);

    // Finance cannot post GRN
    expect(fn () => app(GrnPostingServiceContract::class)->post($grn, $finance))
        ->toThrow(AuthorizationException::class, 'Finance/Accountant');

    // Quiet at 11:59 (3h 59m < 4h)
    (new NotifyOverdueGrnsJob('2026-06-01 11:59:00'))
        ->handle(app(NotificationServiceContract::class), app(SettingsContract::class));
    expect(DB::table('notifications')->where('notifiable_id', $supervisor->id)->count())->toBe(0);

    // Fires at 12:00 (4h >= 4h)
    (new NotifyOverdueGrnsJob('2026-06-01 12:00:00'))
        ->handle(app(NotificationServiceContract::class), app(SettingsContract::class));
    expect(DB::table('notifications')->where('notifiable_id', $supervisor->id)->count())->toBe(1);
});
