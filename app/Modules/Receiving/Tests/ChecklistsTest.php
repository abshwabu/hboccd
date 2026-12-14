<?php

use App\Models\User;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Receiving\Filament\Resources\ChecklistRunResource;
use App\Modules\Receiving\Filament\Resources\ChecklistTemplateResource;
use App\Modules\Receiving\Models\ChecklistRun;
use App\Modules\Receiving\Models\ChecklistTemplate;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);
});

it('seeds Gate Pre-Offload and Pre-GRN-Sign checklists with all Procedures Document items', function (): void {
    $gate = ChecklistTemplate::query()->where('code', ChecklistTemplate::CODE_GATE_PRE_OFFLOAD)->first();
    $grn = ChecklistTemplate::query()->where('code', ChecklistTemplate::CODE_PRE_GRN_SIGN)->first();

    expect($gate)->not->toBeNull()
        ->and($grn)->not->toBeNull();

    $gateKeys = array_column($gate->items, 'key');
    $grnKeys = array_column($grn->items, 'key');

    foreach (['seals_intact', 'documents_match', 'vehicle_clean', 'ppe_worn', 'forklift_operator_licensed', 'area_clear'] as $requiredKey) {
        expect($gateKeys)->toContain($requiredKey)
            ->and($grnKeys)->toContain($requiredKey);
    }
});

it('blocks document progression until every mandatory item is ticked, enforces permissions and branch isolation, and supports custom reusable templates', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    $kofId = (int) DB::table('branches')->where('code', 'KOF')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $security = User::factory()->create();
    $cashier = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    // Use a User model instance as an arbitrary morph subject
    $subjectA = User::factory()->create();
    $subjectB = User::factory()->create();

    $service = app(ChecklistServiceContract::class);

    // Before any run exists, assertComplete blocks progression
    expect($service->isComplete(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA))->toBeFalse()
        ->and(fn () => $service->assertComplete(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA))
        ->toThrow(DomainException::class, 'Gate Pre-Offload Checklist');

    // Unauthorized role cannot record checklist run
    expect(fn () => $service->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA, $shaId, [
        'seals_intact' => true,
    ], $cashier))->toThrow(AuthorizationException::class);

    // Partial completion (5 of 6 mandatory items ticked, area_clear left false) -> still blocks!
    $partial = $service->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA, $shaId, [
        'seals_intact' => ['checked' => true, 'note' => 'Seal #A991 intact'],
        'documents_match' => true,
        'vehicle_clean' => true,
        'ppe_worn' => true,
        'forklift_operator_licensed' => true,
        'area_clear' => false,
    ], $security);

    expect($partial->isComplete)->toBeFalse()
        ->and($partial->completedBy)->toBeNull()
        ->and($partial->completedAt)->toBeNull()
        ->and($partial->missingMandatoryKeys)->toBe(['area_clear'])
        ->and(fn () => $service->assertComplete(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA))
        ->toThrow(DomainException::class, 'Receiving bay / offload area clear and safe');

    // Tick the last mandatory item -> completes run, stamps completed_by & completed_at, assertComplete passes!
    $complete = $service->recordRun(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA, $shaId, [
        'seals_intact' => ['checked' => true, 'note' => 'Seal #A991 intact'],
        'documents_match' => true,
        'vehicle_clean' => true,
        'ppe_worn' => true,
        'forklift_operator_licensed' => true,
        'area_clear' => true,
    ], $security);

    expect($complete->isComplete)->toBeTrue()
        ->and($complete->missingMandatoryKeys)->toBe([])
        ->and($complete->completedBy)->toBe($security->id)
        ->and($complete->completedAt)->not->toBeNull();

    $service->assertComplete(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $subjectA);

    // Reusable template with an optional item (e.g. housekeeping / dispatch)
    ChecklistTemplate::query()->create([
        'code' => 'daily_housekeeping',
        'name' => 'Daily Housekeeping Checklist',
        'items' => [
            ['key' => 'aisles_swept', 'label' => 'Aisles swept', 'mandatory' => true],
            ['key' => 'pest_trap_note', 'label' => 'Optional pest trap remark', 'mandatory' => false],
        ],
        'is_active' => true,
    ]);

    $hk = $service->recordRun('daily_housekeeping', $subjectB, $kofId, [
        'aisles_swept' => true,
        'pest_trap_note' => false,
    ], $gm);
    expect($hk->isComplete)->toBeTrue();

    // Branch isolation: SHA sees only SHA run, KOF sees only KOF run
    app(BranchContextContract::class)->setBranch($shaId);
    expect(ChecklistRun::query()->count())->toBe(1);

    app(BranchContextContract::class)->setBranch($kofId);
    expect(ChecklistRun::query()->count())->toBe(1);

    app(BranchContextContract::class)->setBranch($shaId);

    // Filament resources discovered & render
    expect(Filament::getPanel('admin')->getResources())
        ->toContain(ChecklistTemplateResource::class)
        ->toContain(ChecklistRunResource::class);

    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/checklist-templates')
        ->assertOk()
        ->assertSee('Gate Pre-Offload Checklist')
        ->assertSee('Pre-GRN-Sign Checklist');

    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/checklist-runs')
        ->assertOk()
        ->assertSee('Gate Pre-Offload Checklist');
});
