<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Migration\Contracts\CutoverServiceContract;
use App\Modules\Migration\Models\CutoverSignoff;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class]);
});

test('cut-over freeze, 4-way SoD sign-off, open, and check commands work end-to-end', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();

    $gm = User::factory()->create();
    $fin = User::factory()->create();
    $wh = User::factory()->create();
    $sales = User::factory()->create();

    /** @var CutoverServiceContract $cutover */
    $cutover = app(CutoverServiceContract::class);

    // 1. Check command passes on clean DB
    $this->artisan('erp:cutover:check', ['branch' => 'SHA'])->assertSuccessful();

    // 2. Freeze command freezes branch
    $this->artisan('erp:cutover:freeze', ['branch' => 'SHA', '--date' => '2026-07-01'])->assertSuccessful();
    expect($cutover->isFrozen($sha->id))->toBeTrue();

    // 3. Cannot open before all 4 distinct sign-offs
    $this->artisan('erp:cutover:open', ['branch' => 'SHA'])->assertFailed();

    /** @var CutoverSignoff $signoff */
    $signoff = CutoverSignoff::withoutGlobalScopes()->where('branch_id', $sha->id)->firstOrFail();

    // 4. 4-way SoD: GM cannot also sign as Finance
    $signoff = $cutover->signOff($signoff, 'gm', $gm);
    expect(fn () => $cutover->signOff($signoff, 'finance', $gm))->toThrow(DomainException::class);

    // 4 distinct users sign off -> status becomes signed_off
    $signoff = $cutover->signOff($signoff, 'finance', $fin);
    $signoff = $cutover->signOff($signoff, 'warehouse', $wh);
    $signoff = $cutover->signOff($signoff, 'sales', $sales);
    expect($signoff->status)->toBe(CutoverSignoff::STATUS_SIGNED_OFF);

    // 5. Open command unfreezes and marks LIVE
    $this->artisan('erp:cutover:open', ['branch' => 'SHA'])->assertSuccessful();
    expect($cutover->isFrozen($sha->id))->toBeFalse();
    expect($signoff->refresh()->status)->toBe(CutoverSignoff::STATUS_LIVE);
});

test('parallel run tracks downtime manual entries within 24h and daily paper-vs-system reconciliation', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $supervisor = User::factory()->create();

    /** @var CutoverServiceContract $cutover */
    $cutover = app(CutoverServiceContract::class);

    // Downtime entry within 24h vs late (> 24h)
    $onTime = $cutover->recordDowntimeEntry(
        branchId: $sha->id,
        documentType: 'sales_invoice',
        originalNumber: 'PAPER-INV-001',
        originalDate: '2026-07-01',
        reason: 'Power outage during parallel run',
        actor: $supervisor,
        enteredAt: CarbonImmutable::parse('2026-07-02 10:00:00'),
    );
    expect($onTime->within_24h)->toBeTrue();
    expect($onTime->original_number)->toBe('PAPER-INV-001');

    $late = $cutover->recordDowntimeEntry(
        branchId: $sha->id,
        documentType: 'sales_invoice',
        originalNumber: 'PAPER-INV-002',
        originalDate: '2026-07-01',
        reason: 'Delayed keying',
        actor: $supervisor,
        enteredAt: CarbonImmutable::parse('2026-07-04 10:00:00'),
    );
    expect($late->within_24h)->toBeFalse();

    // Daily parallel-run comparison (paper vs system)
    $rec = $cutover->recordParallelRunComparison(
        branchId: $sha->id,
        runDate: '2026-07-01',
        paperStockCases: 100,
        paperCashEtb: '5000.00',
        paperEmptiesCases: 20,
        supervisor: $supervisor,
        notes: 'Day 1 parallel run',
    );
    expect($rec->stock_diff_cases)->toBe(100);
    expect($rec->cash_diff_etb)->toBe('5000.00');
    expect($rec->empties_diff_cases)->toBe(20);
    expect($rec->is_matched)->toBeFalse();
});
