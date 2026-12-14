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
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\DocumentSignoff;
use App\Modules\Receiving\Models\PutawayTask;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use Illuminate\Support\Facades\DB;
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
        WarehouseLayoutSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);
});

it('renders back-office GRN detail with comparison and linked claims, syncs offline blind counts idempotently by GRN line UUID, and confirms putaway via Field API', function (): void {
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
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $ops->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $storekeeper->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $supervisor->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 50],
    ], $ops);

    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'AA-3-66102',
        'driver_name' => 'Samuel Bekele',
        'driver_id_number' => 'DL-66102',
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

    Sanctum::actingAs($storekeeper);

    // 1. Field API GET /goods-receipts returns blind-count-safe payload (no ordered_qty / delivery_note_qty)
    $listResp = $this->getJson('/api/field/v1/goods-receipts?branch_id='.$shaId)->assertOk();
    expect(array_key_exists('ordered_qty', $listResp->json('data.0.lines.0')))->toBeFalse()
        ->and(array_key_exists('delivery_note_qty', $listResp->json('data.0.lines.0')))->toBeFalse();

    // 2. Offline-tolerant counting via /api/field/v1/sync with per-line client_uuid
    $lineUuid = (string) Str::uuid();
    $cmdUuid1 = (string) Str::uuid();
    $this->postJson('/api/field/v1/sync', [
        'commands' => [
            [
                'uuid' => $cmdUuid1,
                'type' => 'receiving.grn.blind_count',
                'payload' => [
                    'grn_id' => $grn->id,
                    'lines' => [
                        [
                            'line_id' => $line->id,
                            'product_id' => $cokeId,
                            'counted_qty' => 48, // 2 short -> will auto-create claim on compare!
                            'damaged_qty' => 0,
                            'batch_code' => 'LOT-OFFLINE-1',
                            'expiry_date' => '2026-12-15',
                            'decision' => 'accept',
                            'client_uuid' => $lineUuid,
                        ],
                    ],
                ],
                'created_at' => now()->toIso8601String(),
            ],
        ],
    ])->assertOk()->assertJsonPath('results.0.status', 'applied');

    // Replaying with a different command UUID but the SAME GRN line client_uuid is idempotent (preserves 48)!
    $cmdUuid2 = (string) Str::uuid();
    $this->postJson('/api/field/v1/sync', [
        'commands' => [
            [
                'uuid' => $cmdUuid2,
                'type' => 'receiving.grn.blind_count',
                'payload' => [
                    'grn_id' => $grn->id,
                    'lines' => [
                        [
                            'line_id' => $line->id,
                            'product_id' => $cokeId,
                            'counted_qty' => 999, // ignored because $lineUuid was already counted
                            'damaged_qty' => 0,
                            'decision' => 'accept',
                            'client_uuid' => $lineUuid,
                        ],
                    ],
                ],
                'created_at' => now()->toIso8601String(),
            ],
        ],
    ])->assertOk()->assertJsonPath('results.0.status', 'applied');

    expect($line->refresh()->counted_qty)->toBe(48);

    // 3. Compare (raises claim for 2-case shortage) -> verify Filament GRN detail shows comparison + claim link!
    $comp = $grnService->compare($grn->refresh(), $storekeeper);
    $claimNo = $comp['claims_created'][0];

    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/goods-receipts/'.$grn->id)
        ->assertOk()
        ->assertSee($grn->grn_no)
        ->assertSee($claimNo);

    // 4. Complete checklists, signoffs, post GRN, create putaway task, confirm via Field API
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
    $signoffs->recordDriverSignoff($grn, $shaId, 'Samuel Bekele', true, $storekeeper);
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_STOREKEEPER, $storekeeper, DocumentSignoff::METHOD_CONFIRMATION_PIN, '1234');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_GATE_OFFICER, $security, DocumentSignoff::METHOD_CONFIRMATION_PIN, '5678');
    $signoffs->recordUserSignoff($grn, $shaId, DocumentSignoff::ROLE_SUPERVISOR, $supervisor, DocumentSignoff::METHOD_CONFIRMATION_PIN, '9999');

    $grn = app(GrnPostingServiceContract::class)->post($grn->refresh(), $supervisor);
    $tasks = app(PutawaySuggesterContract::class)->createTasksForGrn($grn, $storekeeper);
    $task = $tasks[0];

    Sanctum::actingAs($storekeeper);

    $this->getJson('/api/field/v1/putaway-tasks?branch_id='.$shaId)
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->postJson('/api/field/v1/putaway-tasks/'.$task->id.'/confirm', [
        'target_location_id' => $task->suggested_location_id,
    ], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()
        ->assertJsonPath('data.status', PutawayTask::STATUS_COMPLETED);
});
