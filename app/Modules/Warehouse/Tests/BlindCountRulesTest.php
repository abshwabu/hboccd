<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\Filament\Resources\InvestigationResource;
use App\Modules\Warehouse\Jobs\NotifyDueInvestigationsJob;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\Investigation;
use Filament\Facades\Filament;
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
    ]);
});

it('enforces blind sheet secrecy, SoD Rules 5 & 6, variance investigation (24h due + reminder), second-person recount, and Module 03 reason codes', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $storekeeperRoleId = (int) DB::table('roles')->where('name', 'Storekeeper')->value('id');
    $supervisorRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $picker = User::factory()->create();
    $counter1 = User::factory()->create();
    $counter2 = User::factory()->create();
    $officeUser = User::factory()->create();
    $witness = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $picker->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $counter1->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $counter2->id, 'role_id' => $storekeeperRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $officeUser->id, 'role_id' => $supervisorRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $witness->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    app(SettingsContract::class)->set('tolerance_count', '1', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    $session = app(CountPlannerContract::class)->createManualCount(
        branchId: $shaId,
        type: CountSession::TYPE_SURPRISE,
        plannedDate: '2026-06-10',
        zoneId: null,
        witness: $witness,
        productIds: [$cokeId],
        creator: $officeUser,
    );
    $line = $session->lines->firstOrFail();

    // Record picker on count:{id} chain -> SoD Rule 5 blocks picker from being sole counter!
    app(SeparationOfDutiesContract::class)->assertAndRecord($picker, SodActions::PICK_PERFORM, "count:{$session->id}", $session);

    $blindCounts = app(BlindCountServiceContract::class);

    // SoD Rule 5: picker cannot be sole counter
    expect(fn () => $blindCounts->submitCount1($session, [
        ['line_id' => $line->id, 'count1_cases' => 10, 'count1_loose' => 0],
    ], $picker))->toThrow(Exception::class, 'SoD Rule 5');

    // Blind sheet API NEVER includes system_units or variance_units
    Sanctum::actingAs($counter1);
    $sheet = $this->getJson('/api/field/v1/count-sessions/'.$session->id.'/blind-sheet')->assertOk();
    expect(array_key_exists('system_units', $sheet->json('data.lines.0')))->toBeFalse()
        ->and(array_key_exists('variance_units', $sheet->json('data.lines.0')))->toBeFalse();

    // Counter 1 submits physical count: 47 cases, 0 loose (= 1,128 units)
    $this->postJson('/api/field/v1/count-sessions/'.$session->id.'/count1', [
        'lines' => [[
            'line_id' => $line->id,
            'count1_cases' => 47,
            'count1_loose' => 0,
            'client_uuid' => (string) Str::uuid(),
        ]],
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();

    // SoD Rule 6: counter1 CANNOT view or enter system quantity!
    expect(fn () => $blindCounts->enterSystemQuantities($session->refresh(), $counter1, [$line->id => 50 * 24]))
        ->toThrow(Exception::class, 'SoD Rule 6');

    // Office user enters system quantity (50 cases = 1,200 units) -> variance = -72 units (-3 cases > 1 case tolerance)
    // Creates a 24h Investigation and requires a second-person recount!
    $sysResult = $blindCounts->enterSystemQuantities($session->refresh(), $officeUser, [$line->id => 50 * 24]);

    expect($sysResult['status'])->toBe(CountSession::STATUS_SYSTEM_ENTERED)
        ->and($sysResult['recount_required_line_ids'])->toBe([$line->id])
        ->and($sysResult['investigations_created'])->toHaveCount(1)
        ->and($line->refresh()->variance_units)->toBe(-72);

    $inv = Investigation::withoutGlobalScopes()->findOrFail($sysResult['investigations_created'][0]);
    expect($inv->status)->toBe(Investigation::STATUS_OPEN)
        ->and((int) round($inv->created_at->diffInHours($inv->due_at)))->toBe(24);

    // Investigation reminder job fires when within 4h of due_at
    (new NotifyDueInvestigationsJob(4, $inv->due_at->subHours(2)->toDateTimeString()))
        ->handle(app(NotificationServiceContract::class));
    expect(DB::table('notifications')->where('notifiable_id', $inv->owner_id)->count())->toBe(1);

    // Same counter1 CANNOT perform recount (must be second person!)
    expect(fn () => $blindCounts->submitRecount($session->refresh(), [
        ['line_id' => $line->id, 'recount_cases' => 47, 'recount_loose' => 0, 'reason_code' => 'B'],
    ], $counter1))->toThrow(DomainException::class, 'second person');

    // Invalid reason code ('Z') rejected; valid Module 03 reason code ('B') accepted by counter2!
    expect(fn () => $blindCounts->submitRecount($session->refresh(), [
        ['line_id' => $line->id, 'recount_cases' => 47, 'recount_loose' => 0, 'reason_code' => 'Z'],
    ], $counter2))->toThrow(InvalidArgumentException::class);

    $session = $blindCounts->submitRecount($session->refresh(), [
        ['line_id' => $line->id, 'recount_cases' => 47, 'recount_loose' => 0, 'reason_code' => 'B', 'notes' => '3 broken crates confirmed'],
    ], $counter2);

    expect($session->status)->toBe(CountSession::STATUS_REVIEWING)
        ->and($line->refresh()->recounter_id)->toBe($counter2->id)
        ->and($line->reason_code)->toBe('B');

    // Resolve investigation with findings
    $inv = $blindCounts->resolveInvestigation($inv, 'Confirmed 3 broken crates from forklift incident; adjustment requested.', $officeUser);
    expect($inv->status)->toBe(Investigation::STATUS_RESOLVED);

    // Filament InvestigationResource discovered & renders
    expect(Filament::getPanel('admin')->getResources())->toContain(InvestigationResource::class);
    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/investigations')
        ->assertOk()
        ->assertSee('forklift incident');
});
