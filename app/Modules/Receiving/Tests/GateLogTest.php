<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Filament\Resources\GateLogResource;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\GateLog;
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
        ChecklistTemplateSeeder::class,
    ]);
});

it('enforces document-flag gate before admission, Gate Pre-Offload checklist before offloading, and full gate lifecycle', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $security = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $service = app(GateLogServiceContract::class);

    // Record arrival with missing bottler_invoice flag
    $gateLog = $service->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'aa-3-88421',
        'driver_name' => 'Abebe Kebede',
        'driver_id_number' => 'ET-DL-99881',
        'load_number' => 'LOAD-2026-09',
        'seal_number' => 'SEAL-44021',
        'documents_received' => [
            'delivery_note' => true,
            'bottler_invoice' => false,
        ],
    ], $security);

    expect($gateLog->gate_log_no)->toStartWith('SHA-GTL-')
        ->and($gateLog->truck_plate)->toBe('AA-3-88421')
        ->and($gateLog->status)->toBe(GateLog::STATUS_ARRIVED);

    // Cannot move to admitted without required documents flagged
    expect(fn () => $service->admit($gateLog, null, $security))
        ->toThrow(DomainException::class, 'bottler_invoice');

    // Flagging both required documents allows admission
    $gateLog = $service->admit($gateLog, [
        'delivery_note' => true,
        'bottler_invoice' => true,
    ], $security);
    expect($gateLog->status)->toBe(GateLog::STATUS_ADMITTED)
        ->and($gateLog->admitted_at)->not->toBeNull();

    // Cannot move to offloading without Gate Pre-Offload Checklist complete
    expect(fn () => $service->startOffloading($gateLog, $security))
        ->toThrow(DomainException::class, 'Gate Pre-Offload Checklist');

    // Complete Gate Pre-Offload Checklist -> startOffloading succeeds
    app(ChecklistServiceContract::class)->recordRun(
        ChecklistTemplate::CODE_GATE_PRE_OFFLOAD,
        $gateLog,
        $shaId,
        [
            'seals_intact' => true,
            'documents_match' => true,
            'vehicle_clean' => true,
            'ppe_worn' => true,
            'forklift_operator_licensed' => true,
            'area_clear' => true,
        ],
        $security,
    );

    $gateLog = $service->startOffloading($gateLog, $security);
    expect($gateLog->status)->toBe(GateLog::STATUS_OFFLOADING)
        ->and($gateLog->offloading_started_at)->not->toBeNull();

    // Release truck
    $gateLog = $service->release($gateLog, $security);
    expect($gateLog->status)->toBe(GateLog::STATUS_RELEASED)
        ->and($gateLog->released_at)->not->toBeNull();

    // Filament resource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(GateLogResource::class);
    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/gate-logs')
        ->assertOk()
        ->assertSee('AA-3-88421');
});

it('supports Security Officer Field PWA API (idempotent arrival, document/seal photos, admit guard, and offline sync)', function (): void {
    Storage::fake('local');

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $security = User::factory()->create();

    DB::table('role_assignments')->insert([
        'user_id' => $security->id,
        'role_id' => $securityRoleId,
        'branch_id' => $shaId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Sanctum::actingAs($security);

    $idempotencyKey = (string) Str::uuid();
    $payload = [
        'branch_id' => $shaId,
        'truck_plate' => 'OR-2-55110',
        'driver_name' => 'Bekele Tadesse',
        'driver_id_number' => 'ID-77120',
        'seal_number' => 'SEAL-881',
        'documents_received' => [
            'delivery_note' => true,
            'bottler_invoice' => false,
        ],
    ];

    $first = $this->postJson('/api/field/v1/gate-logs', $payload, ['Idempotency-Key' => $idempotencyKey])
        ->assertCreated();

    $gateLogId = (int) $first->json('data.id');

    // Replay with same Idempotency-Key returns same record without duplicating
    $this->postJson('/api/field/v1/gate-logs', $payload, ['Idempotency-Key' => $idempotencyKey])
        ->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true');

    expect(GateLog::withoutGlobalScopes()->count())->toBe(1);

    // Upload document photo and seal photo
    $this->post('/api/field/v1/gate-logs/'.$gateLogId.'/photos', [
        'photo_type' => 'document',
        'file' => UploadedFile::fake()->image('delivery-note.jpg', 640, 480),
    ])->assertCreated();

    $this->post('/api/field/v1/gate-logs/'.$gateLogId.'/photos', [
        'photo_type' => 'seal',
        'file' => UploadedFile::fake()->image('seal.jpg', 640, 480),
    ])->assertCreated();

    expect(DB::table('attachments')->where('attachable_id', $gateLogId)->count())->toBe(2);

    // Admit fails (422) when bottler_invoice is not flagged
    $this->postJson('/api/field/v1/gate-logs/'.$gateLogId.'/admit', [
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => false],
    ])->assertUnprocessable();

    // Admit succeeds once both documents are flagged
    $this->postJson('/api/field/v1/gate-logs/'.$gateLogId.'/admit', [
        'documents_received' => ['delivery_note' => true, 'bottler_invoice' => true],
    ])->assertOk()->assertJsonPath('data.status', GateLog::STATUS_ADMITTED);

    // Offline sync command creates another gate log cleanly
    $syncUuid = (string) Str::uuid();
    $this->postJson('/api/field/v1/sync', [
        'commands' => [
            [
                'uuid' => $syncUuid,
                'type' => 'receiving.gate_log.arrive',
                'payload' => [
                    'branch_id' => $shaId,
                    'truck_plate' => 'AA-3-11223',
                    'driver_name' => 'Offline Driver',
                    'driver_id_number' => 'ID-OFF-1',
                    'client_uuid' => $syncUuid,
                ],
                'created_at' => now()->toIso8601String(),
            ],
        ],
    ])->assertOk()->assertJsonPath('results.0.status', 'applied');

    expect(GateLog::withoutGlobalScopes()->where('truck_plate', 'AA-3-11223')->exists())->toBeTrue();
});
