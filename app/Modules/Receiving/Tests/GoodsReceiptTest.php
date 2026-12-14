<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\DeviationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Filament\Resources\GoodsReceiptResource;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\GoodsReceiptLine;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);
});

it('enforces blind count (409 before count), REC-05 photos, shelf-life flagging, returnables balance, automatic claims, and tolerance_receiving supervisor flag', function (): void {
    Storage::fake('local');

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $storekeeper = User::factory()->create();
    $security = User::factory()->create();
    $ops = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $storekeeper->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $ops->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    app(SettingsContract::class)->set('tolerance_receiving', '2', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    // Ensure Fanta requires at least 60 days remaining shelf life
    DB::table('products')->where('id', $fantaId)->update(['min_remaining_shelf_life_days' => 60]);

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
        ['product_id' => $fantaId, 'qty_cases' => 50],
    ], $ops);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-90122',
        'driver_name' => 'Girma Tesfaye',
        'driver_id_number' => 'DL-4451',
        'po_id' => $po->id,
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    Sanctum::actingAs($storekeeper);

    // 1. Create draft GRN via API -> blind-count payload NEVER exposes ordered_qty or delivery_note_qty
    $createResp = $this->postJson('/api/field/v1/goods-receipts', [
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'po_id' => $po->id,
        'received_at' => '2026-06-01 10:00:00',
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

    $grnId = (int) $createResp->json('data.id');
    $linesData = $createResp->json('data.lines');
    expect($linesData)->toHaveCount(2)
        ->and(array_key_exists('ordered_qty', $linesData[0]))->toBeFalse()
        ->and(array_key_exists('delivery_note_qty', $linesData[0]))->toBeFalse();

    // 2. Comparison endpoint MUST return 409 Conflict before blind count is saved!
    $this->getJson('/api/field/v1/goods-receipts/'.$grnId.'/comparison')
        ->assertStatus(409);

    $cokeLineId = collect($linesData)->firstWhere('product_id', $cokeId)['id'];
    $fantaLineId = collect($linesData)->firstWhere('product_id', $fantaId)['id'];

    // 3. Fanta expiry is only 20 days away (< 60 days min) -> defaults to quarantine -> fails REC-05 without photo!
    $this->postJson('/api/field/v1/goods-receipts/'.$grnId.'/blind-count', [
        'lines' => [
            [
                'line_id' => $cokeLineId,
                'product_id' => $cokeId,
                'counted_qty' => 96,
                'damaged_qty' => 2,
                'expiry_date' => '2026-12-01',
                'batch_code' => 'BATCH-C1',
                'decision' => 'accept',
            ],
            [
                'line_id' => $fantaLineId,
                'product_id' => $fantaId,
                'counted_qty' => 50,
                'damaged_qty' => 0,
                'expiry_date' => '2026-06-21',
                'batch_code' => 'BATCH-F-SHORT',
                'decision' => 'accept', // will be forced to quarantine due to shelf life -> needs photo!
            ],
        ],
    ])->assertUnprocessable();

    // 4. Upload REC-05 photo for Fanta line -> blind count succeeds!
    $this->post('/api/field/v1/goods-receipts/'.$grnId.'/lines/'.$fantaLineId.'/photos', [
        'file' => UploadedFile::fake()->image('short-expiry.jpg', 640, 480),
    ])->assertCreated();

    $countResp = $this->postJson('/api/field/v1/goods-receipts/'.$grnId.'/blind-count', [
        'lines' => [
            [
                'line_id' => $cokeLineId,
                'product_id' => $cokeId,
                'counted_qty' => 96,
                'damaged_qty' => 2,
                'expiry_date' => '2026-12-01',
                'batch_code' => 'BATCH-C1',
                'quality_issue' => 'broken',
                'decision' => 'accept',
            ],
            [
                'line_id' => $fantaLineId,
                'product_id' => $fantaId,
                'counted_qty' => 50,
                'damaged_qty' => 0,
                'expiry_date' => '2026-06-21',
                'batch_code' => 'BATCH-F-SHORT',
                'decision' => 'accept',
            ],
        ],
        'empties_received' => [
            ['type' => 'empty_cases', 'qty' => 150],
            ['type' => 'pallets', 'qty' => 6],
        ],
        'empties_returned' => [
            ['type' => 'empty_cases', 'qty' => 120],
            ['type' => 'pallets', 'qty' => 6],
        ],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();

    $fantaSaved = collect($countResp->json('data.lines'))->firstWhere('product_id', $fantaId);
    $cokeSaved = collect($countResp->json('data.lines'))->firstWhere('product_id', $cokeId);

    expect($cokeSaved['accepted_qty'])->toBe(94) // 96 counted - 2 damaged
        ->and($fantaSaved['shelf_life_flagged'])->toBeTrue()
        ->and($fantaSaved['decision'])->toBe(GoodsReceiptLine::DECISION_QUARANTINE)
        ->and($fantaSaved['accepted_qty'])->toBe(0)
        ->and($countResp->json('data.empties_balance.net_balance'))->toBe(30) // 156 received - 126 returned = 30 owed to bottler
        ->and($countResp->json('data.empties_balance.direction'))->toBe('owed_to_bottler');

    // 5. Comparison endpoint now returns 200 with Ordered, On delivery note, Received, Accepted, Damaged/rejected
    //    AND automatically creates claims (shortage 4 Coke, damage 2 Coke, expiry 50 Fanta) + flags supervisor sign-off!
    $compResp = $this->getJson('/api/field/v1/goods-receipts/'.$grnId.'/comparison')
        ->assertOk();

    expect($compResp->json('data.status'))->toBe(GoodsReceipt::STATUS_COMPARED)
        ->and($compResp->json('data.requires_supervisor_signoff'))->toBeTrue()
        ->and($compResp->json('data.claims_created'))->toHaveCount(3);

    $cokeComp = collect($compResp->json('data.lines'))->firstWhere('product_id', $cokeId);
    expect($cokeComp['ordered_qty'])->toBe(100)
        ->and($cokeComp['delivery_note_qty'])->toBe(100)
        ->and($cokeComp['received_qty'])->toBe(96)
        ->and($cokeComp['accepted_qty'])->toBe(94)
        ->and($cokeComp['damaged_or_rejected_qty'])->toBe(2);

    // Claims exist in DB with deadline set
    expect(DB::table('claims')->where('grn_id', $grnId)->count())->toBe(3);

    // Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(GoodsReceiptResource::class);
    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/goods-receipts')
        ->assertOk()
        ->assertSee($compResp->json('data.grn_no'));
});

it('allows unordered GRN only with is_unordered true, no PO link, and a GM-approved unordered_receipt Deviation Log', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $storekeeper = User::factory()->create();
    $security = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $storekeeper->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-77001',
        'driver_name' => 'Emergency Driver',
        'driver_id_number' => 'DL-EMG-1',
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ], $security);
    $gateLog = $gateService->admit($gateLog, null, $security);

    $grnService = app(GoodsReceiptServiceContract::class);

    // Without deviation_id -> rejected
    expect(fn () => $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'is_unordered' => true,
        'lines' => [['product_id' => $cokeId, 'delivery_note_qty' => 20]],
    ], $storekeeper))->toThrow(DomainException::class);

    // Log & GM-approve unordered_receipt deviation
    $deviation = app(DeviationServiceContract::class)->request(
        process: 'unordered_receipt',
        reason: 'Emergency holiday replenishment truck from EABSC',
        document: $gateLog,
        requestedBy: $storekeeper,
    );
    app(DeviationServiceContract::class)->approve($deviation, $gm);

    $grn = $grnService->createDraft([
        'branch_id' => $shaId,
        'gate_log_id' => $gateLog->id,
        'is_unordered' => true,
        'deviation_id' => $deviation->id,
        'lines' => [['product_id' => $cokeId, 'delivery_note_qty' => 20]],
    ], $storekeeper);

    expect($grn->is_unordered)->toBeTrue()
        ->and($grn->po_id)->toBeNull()
        ->and($grn->deviation_id)->toBe($deviation->id);
});
