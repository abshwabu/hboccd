<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Warehouse\Contracts\AdjustmentServiceContract;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Contracts\CountPlannerContract;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\HousekeepingServiceContract;
use App\Modules\Warehouse\Contracts\QuarantineAndRecallServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Contracts\WarehouseAlertAndKpiServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Events\StockAdjustmentPosted;
use App\Modules\Warehouse\Filament\Resources\AdjustmentRequestResource;
use App\Modules\Warehouse\Filament\Resources\DestructionCertificateResource;
use App\Modules\Warehouse\Filament\Resources\HousekeepingLogResource;
use App\Modules\Warehouse\Filament\Resources\QuarantineCaseResource;
use App\Modules\Warehouse\Models\AdjustmentRequest;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\CountLine;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\DestructionCertificate;
use App\Modules\Warehouse\Models\Investigation;
use App\Modules\Warehouse\Models\KpiSnapshot;
use App\Modules\Warehouse\Models\QuarantineCase;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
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

function makeWhActor(string $roleName, ?int $branchId): User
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

it('1-3. executes the end-to-end counting cycle, enforces blind-count & 24h investigation, and enforces Adjustment SoD + GM limit', function (): void {
    Event::fake([StockAdjustmentPosted::class]);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $counter1 = makeWhActor('Warehouse Manager/Supervisor', $shaId);
    $counter2 = makeWhActor('Storekeeper', $shaId);
    $requester = makeWhActor('Operations Manager', $shaId);
    $approver = makeWhActor('Warehouse Manager/Supervisor', $shaId);
    $poster = makeWhActor('Operations Manager', $shaId);
    $gm = makeWhActor('Owner/General Manager', null);

    app(SettingsContract::class)->set('tolerance_count', '1', $shaId, '2026-01-01', $gm->id);
    app(SettingsContract::class)->set('adjustment_gm_limit', '1000.00', $shaId, '2026-01-01', $gm->id);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $mainLocId = (int) DB::table('locations')
        ->join('zones', 'zones.id', '=', 'locations.zone_id')
        ->where('locations.branch_id', $shaId)
        ->where('zones.type', 'main')
        ->value('locations.id');

    $batch = Batch::query()->create([
        'product_id' => $cokeId,
        'batch_code' => 'LOT-ADJ-1',
        'production_date' => '2026-05-01',
        'expiry_date' => '2027-05-01',
    ]);

    // Receive 50 cases (= 1,200 units)
    app(StockServiceContract::class)->receive(
        $cokeId,
        $batch->id,
        $mainLocId,
        Qty::fromCases(50, 24),
        StockStatus::AVAILABLE,
        new StockDocumentRef('opening', 1, 'OPN-001', $gm->id),
    );

    // Plan surprise count
    $session = app(CountPlannerContract::class)->createManualCount(
        $shaId,
        CountSession::TYPE_SURPRISE,
        '2026-06-15',
        null,
        null,
        [$cokeId],
        $requester,
    );
    $line = $session->lines->firstOrFail();

    // Counter payload NEVER contains system_units
    $blindCounts = app(BlindCountServiceContract::class);
    $payload = $blindCounts->blindSheetPayload($session, $counter1);
    expect(array_key_exists('system_units', $payload['lines'][0]))->toBeFalse();

    // Counter 1 counts 45 cases (5 cases short = -120 units)
    $blindCounts->submitCount1($session, [[
        'line_id' => $line->id,
        'count1_cases' => 45,
        'count1_loose' => 0,
    ]], $counter1);

    // Office user enters system quantities -> 24h investigation created
    $sys = $blindCounts->enterSystemQuantities($session->refresh(), $requester);
    expect($sys['status'])->toBe(CountSession::STATUS_SYSTEM_ENTERED)
        ->and($sys['recount_required_line_ids'])->toBe([$line->id])
        ->and($sys['investigations_created'])->toHaveCount(1);

    $inv = Investigation::withoutGlobalScopes()->findOrFail($sys['investigations_created'][0]);
    expect((int) round($inv->created_at->diffInHours($inv->due_at)))->toBe(24);

    // Second person recounts 45 cases with reason B (Breakage)
    $blindCounts->submitRecount($session->refresh(), [[
        'line_id' => $line->id,
        'recount_cases' => 45,
        'recount_loose' => 0,
        'reason_code' => 'B',
    ]], $counter2);

    // Create adjustment request for -120 units (~5 cases * 504.43 = ~2,522.17 ETB > 1,000.00 GM limit!)
    $adjService = app(AdjustmentServiceContract::class);
    $adj = $adjService->createAndRequest([
        'branch_id' => $shaId,
        'count_session_id' => $session->id,
        'reason' => 'B — Breakage confirmed on recount',
        'independent_recount_ref' => $session->count_no,
        'explanation' => '5 cases crushed during stacking',
        'corrective_action' => 'Retrained forklift operator',
    ], [[
        'product_id' => $cokeId,
        'batch_id' => $batch->id,
        'location_id' => $mainLocId,
        'qty_delta_units' => -120,
    ]], $requester);

    expect($adj->requires_gm_approval)->toBeTrue()
        ->and($adj->status)->toBe(AdjustmentRequest::STATUS_REQUESTED);

    // SoD: requester cannot approve own adjustment
    expect(fn () => $adjService->approve($adj, $requester))
        ->toThrow(DomainException::class, 'SoD Rule 6');

    // First manager approves -> still waiting for GM approval!
    $adj = $adjService->approve($adj, $approver);
    expect($adj->status)->toBe(AdjustmentRequest::STATUS_REQUESTED)
        ->and($adj->approved_by)->toBe($approver->id)
        ->and($adj->gm_approved_by)->toBeNull();

    // Non-GM cannot give second GM approval
    expect(fn () => $adjService->approve($adj, $poster))
        ->toThrow(AuthorizationException::class);

    // GM approves -> status moves to approved
    $adj = $adjService->approve($adj, $gm);
    expect($adj->status)->toBe(AdjustmentRequest::STATUS_APPROVED)
        ->and($adj->gm_approved_by)->toBe($gm->id);

    // SoD: counter1 cannot post, requester cannot post, approver cannot post!
    expect(fn () => $adjService->post($adj, $counter1))->toThrow(DomainException::class, 'SoD Rule 6')
        ->and(fn () => $adjService->post($adj, $requester))->toThrow(DomainException::class, 'SoD Rule 6')
        ->and(fn () => $adjService->post($adj, $approver))->toThrow(DomainException::class, 'SoD Rule 6');

    // Distinct 3rd user ($poster) posts -> stock adjusted from 1,200 to 1,080 units, event dispatched!
    $adj = $adjService->post($adj, $poster);
    expect($adj->status)->toBe(AdjustmentRequest::STATUS_POSTED)
        ->and($session->refresh()->status)->toBe(CountSession::STATUS_CLOSED);

    Event::assertDispatched(StockAdjustmentPosted::class);

    $finalBalance = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('product_id', $cokeId)
        ->where('batch_id', $batch->id)
        ->where('location_id', $mainLocId)
        ->where('status', StockStatus::AVAILABLE)
        ->sum('quantity_units');
    expect($finalBalance)->toBe(45 * 24);
});

it('4. moves expired stock to expired_hold (never allocated), enforces Quality Officer quarantine decisions, and requires two distinct witnesses for destruction write-off', function (): void {
    Storage::fake('local');

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $quality = makeWhActor('Quality and Safety Officer', $shaId);
    $supervisor = makeWhActor('Warehouse Manager/Supervisor', $shaId);
    $finance = makeWhActor('Finance/Accountant', $shaId);
    $gm = makeWhActor('Owner/General Manager', null);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $mainLocId = (int) DB::table('locations')
        ->join('zones', 'zones.id', '=', 'locations.zone_id')
        ->where('locations.branch_id', $shaId)
        ->where('zones.type', 'main')
        ->value('locations.id');
    $expiredHoldLocId = (int) DB::table('locations')
        ->join('zones', 'zones.id', '=', 'locations.zone_id')
        ->where('locations.branch_id', $shaId)
        ->where('zones.type', 'expired_hold')
        ->value('locations.id');

    $expiredBatch = Batch::query()->create([
        'product_id' => $cokeId,
        'batch_code' => 'LOT-EXP-OLD',
        'production_date' => '2025-01-01',
        'expiry_date' => '2026-05-01',
    ]);

    app(StockServiceContract::class)->receive(
        $cokeId,
        $expiredBatch->id,
        $mainLocId,
        Qty::fromCases(10, 24),
        StockStatus::AVAILABLE,
        new StockDocumentRef('opening', 2, 'OPN-002', $gm->id),
    );

    // FEFO never allocates expired stock
    expect(fn () => app(FefoAllocatorContract::class)->allocate($cokeId, 24, $shaId, ['as_of' => CarbonImmutable::parse('2026-06-01')]))
        ->toThrow(Exception::class);

    // Nightly job moves expired available stock to expired_hold zone (status = quarantine) and alerts
    $qrService = app(QuarantineAndRecallServiceContract::class);
    $moved = $qrService->moveExpiredStockToHold($shaId, CarbonImmutable::parse('2026-06-01'));
    expect($moved)->toBe(240);

    $atExpiredHold = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('batch_id', $expiredBatch->id)
        ->where('location_id', $expiredHoldLocId)
        ->where('status', StockStatus::QUARANTINE)
        ->sum('quantity_units');
    expect($atExpiredHold)->toBe(240);

    // Open quarantine case -> upload evidence photo via Field API -> restock refused because expired -> destroy opens certificate!
    $qCase = $qrService->openQuarantineCase($shaId, QuarantineCase::SOURCE_COUNT, $cokeId, $expiredBatch->id, 240, $expiredHoldLocId, 'Expired batch', $supervisor);

    Sanctum::actingAs($quality);
    $this->post('/api/field/v1/quarantine-cases/'.$qCase->id.'/photos', [
        'file' => UploadedFile::fake()->image('expired-bottles.jpg', 320, 240),
    ])->assertCreated();

    expect(fn () => $qrService->decideQuarantineCase($qCase, QuarantineCase::DECISION_RESTOCK, $quality))
        ->toThrow(DomainException::class, 'expired');

    $qCase = $qrService->decideQuarantineCase($qCase, QuarantineCase::DECISION_DESTROY, $quality, 'Approved for disposal');
    expect($qCase->destruction_certificate_id)->not->toBeNull();

    $cert = DestructionCertificate::withoutGlobalScopes()->findOrFail($qCase->destruction_certificate_id);

    // Same user as both witnesses fails!
    expect(fn () => $qrService->signAndPostDestruction($cert, $quality, $quality, $supervisor))
        ->toThrow(DomainException::class, 'two different');

    // Two distinct authorised witnesses succeed -> stock moves to WRITTEN_OFF and quarantine case closes!
    $cert = $qrService->signAndPostDestruction($cert, $quality, $finance, $supervisor);
    expect($cert->status)->toBe(DestructionCertificate::STATUS_POSTED)
        ->and($qCase->refresh()->status)->toBe(QuarantineCase::STATUS_CLOSED);

    $writtenOff = (int) DB::table('stock_balances')
        ->where('branch_id', $shaId)
        ->where('batch_id', $expiredBatch->id)
        ->where('status', StockStatus::WRITTEN_OFF)
        ->sum('quantity_units');
    expect($writtenOff)->toBe(240);
});

it('5. recalls a batch by blocking it, isolating stock to quarantine, and listing customers who received it', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $quality = makeWhActor('Quality and Safety Officer', $shaId);
    $gm = makeWhActor('Owner/General Manager', null);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $mainLocId = (int) DB::table('locations')
        ->join('zones', 'zones.id', '=', 'locations.zone_id')
        ->where('locations.branch_id', $shaId)
        ->where('zones.type', 'main')
        ->value('locations.id');

    $customerId = (int) DB::table('customers')->insertGetId([
        'branch_id' => $shaId,
        'code' => 'CUST-RCL-1',
        'name' => 'Rift Valley Mini Market',
        'type' => 'cash',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $batch = Batch::query()->create([
        'product_id' => $cokeId,
        'batch_code' => 'LOT-RECALL-77',
        'production_date' => '2026-05-01',
        'expiry_date' => '2027-05-01',
    ]);

    $stock = app(StockServiceContract::class);
    $stock->receive($cokeId, $batch->id, $mainLocId, Qty::fromCases(20, 24), StockStatus::AVAILABLE, new StockDocumentRef('grn', 1, 'GRN-1', $gm->id));
    // Issue 5 cases to customer
    $stock->issue($cokeId, $batch->id, $mainLocId, Qty::fromCases(5, 24), new StockDocumentRef('customer_delivery', $customerId, 'INV-RCL-1', $gm->id));

    $result = app(QuarantineAndRecallServiceContract::class)->recallBatch($batch->id, 'Bottler contamination recall', $quality);

    expect($batch->refresh()->isBlocked())->toBeTrue()
        ->and($result['isolated_units'])->toBe(15 * 24)
        ->and($result['affected_documents'])->toHaveCount(1)
        ->and($result['affected_documents'][0]['customer_name'])->toBe('Rift Valley Mini Market')
        ->and($result['affected_documents'][0]['qty_units'])->toBe(5 * 24);
});

it('6. alerts near-expiry batches at 30 & 15 days to Sales Manager, computes 99/100 = 99% KPI snapshot, enforces daily housekeeping, and renders Filament screens', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $salesMgr = makeWhActor('Sales Manager', $shaId);
    $supervisor = makeWhActor('Warehouse Manager/Supervisor', $shaId);
    $gm = makeWhActor('Owner/General Manager', null);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $mainLocId = (int) DB::table('locations')
        ->join('zones', 'zones.id', '=', 'locations.zone_id')
        ->where('locations.branch_id', $shaId)
        ->where('zones.type', 'main')
        ->value('locations.id');

    $batch10d = Batch::query()->create([
        'product_id' => $cokeId,
        'batch_code' => 'LOT-10D',
        'production_date' => '2026-01-01',
        'expiry_date' => '2026-06-11',
    ]);
    $batch25d = Batch::query()->create([
        'product_id' => $cokeId,
        'batch_code' => 'LOT-25D',
        'production_date' => '2026-01-01',
        'expiry_date' => '2026-06-26',
    ]);

    $stock = app(StockServiceContract::class);
    $stock->receive($cokeId, $batch10d->id, $mainLocId, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 10, 'GRN-10', $gm->id));
    $stock->receive($cokeId, $batch25d->id, $mainLocId, 24, StockStatus::AVAILABLE, new StockDocumentRef('grn', 11, 'GRN-11', $gm->id));

    // Near-expiry alerts at 30 and 15 days -> 2 batches within 30d, 1 batch within 15d; Sales Manager notified!
    $alerts = app(WarehouseAlertAndKpiServiceContract::class);
    $nearExpiry = $alerts->runNearExpiryAlerts($shaId, CarbonImmutable::parse('2026-06-01'));
    expect($nearExpiry[30])->toHaveCount(2)
        ->and($nearExpiry[15])->toHaveCount(1)
        ->and(DB::table('notifications')->where('notifiable_id', $salesMgr->id)->count())->toBe(1);

    // KPI snapshot: 99 matched of 100 count lines = 99.0000%
    $session = CountSession::withoutGlobalScopes()->create([
        'branch_id' => $shaId,
        'count_no' => 'SHA-CNT-KPI-01',
        'type' => CountSession::TYPE_MONTHLY_FULL,
        'planned_date' => '2026-06-28',
        'status' => CountSession::STATUS_CLOSED,
    ]);
    $rows = [];
    for ($i = 1; $i <= 100; $i++) {
        $rows[] = [
            'session_id' => $session->id,
            'product_id' => $cokeId,
            'system_units' => 100,
            'variance_units' => $i === 100 ? -24 : 0, // 99 matched, 1 mismatched
            'reason_code' => $i === 100 ? 'B' : null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
    CountLine::query()->insert($rows);

    $kpis = $alerts->computeMonthlyKpis($shaId, '2026-06');
    expect($kpis['count_accuracy']->metric)->toBe(KpiSnapshot::METRIC_COUNT_ACCURACY_PCT)
        ->and($kpis['count_accuracy']->value)->toBe('99.0000')
        ->and($kpis['count_accuracy']->metadata['matched_lines'])->toBe(99)
        ->and($kpis['count_accuracy']->metadata['total_lines'])->toBe(100);

    // Daily housekeeping: missing raises alert; completing & signing clears alert!
    $hk = app(HousekeepingServiceContract::class);
    expect($hk->alertIfMissing($shaId, '2026-06-15'))->toBeTrue();

    $log = $hk->completeAndSign($shaId, '2026-06-15', [
        'cleanliness' => true,
        'temperature_and_ventilation' => true,
        'leaks' => true,
        'pests' => true,
    ], $supervisor, 'All clean');
    expect($log->signed_at)->not->toBeNull()
        ->and($hk->alertIfMissing($shaId, '2026-06-15'))->toBeFalse();

    // Filament resources discovered & render
    expect(Filament::getPanel('admin')->getResources())
        ->toContain(AdjustmentRequestResource::class)
        ->toContain(QuarantineCaseResource::class)
        ->toContain(DestructionCertificateResource::class)
        ->toContain(HousekeepingLogResource::class);

    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/adjustment-requests')->assertOk();
    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/quarantine-cases')->assertOk();
    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/destruction-certificates')->assertOk();
    $this->actingAs($gm, 'web')->withSession(['core.branch_id' => $shaId])
        ->get('/admin/housekeeping-logs')->assertOk();
});
