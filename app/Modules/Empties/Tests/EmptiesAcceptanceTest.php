<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Contracts\EmptiesReconciliationServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\DTOs\BottlerEmptiesMovementDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Models\EmptiesReceipt;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Warehouse\Models\Investigation;
use App\Support\Exceptions\ImmutableDocumentException;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $this->kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $clerkRoleId = (int) DB::table('roles')->where('name', 'Empties Clerk')->value('id');
    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->clerk = User::factory()->create();
    $this->opsManager = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->clerk->id, 'role_id' => $clerkRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->opsManager->id, 'role_id' => $opsRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->cokePetId = (int) DB::table('products')->where('code', 'COKE-500-PET-12')->value('id');
    $this->emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');

    $this->bottleItemId = (int) DB::table('returnable_items')->where('type', 'bottle')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');
    $this->palletItemId = (int) DB::table('returnable_items')->where('type', 'pallet')->value('id');

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-EMP-ACC-01',
        'name' => 'Shashemene Empties Acceptance Account',
        'type' => Customer::TYPE_ACCOUNT,
        'credit_limit' => '100000.00',
    ]);

    $this->bottler = Supplier::query()->where('type', Supplier::TYPE_BOTTLER)->firstOrFail();

    $this->dummyDoc = new class extends Model
    {
        protected $table = 'customers';
    };
    $this->dummyDoc->id = 7777;
    $this->dummyDoc->exists = true;
});

test('acceptance: bottler 2,100 cases received and 1,800 sent back increases balance owed by 300 cases in components and ETB plus pallets', function (): void {
    /** @var BottlerEmptiesRecorder $recorder */
    $recorder = app(BottlerEmptiesRecorder::class);
    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);

    $recorder->record(new BottlerEmptiesMovementDTO(
        branchId: $this->sha->id,
        grnId: 901,
        grnNo: 'GRN-SHA-2026-000901',
        supplierId: $this->bottler->id,
        movementDate: '2026-12-14',
        emptiesReceived: [
            ['type' => 'empty_cases', 'product_id' => $this->emptyCaseId, 'qty' => 2100],
            ['type' => 'pallets', 'product_id' => null, 'qty' => 42],
        ],
        emptiesReturned: [
            ['type' => 'empty_cases', 'product_id' => $this->emptyCaseId, 'qty' => 1800],
            ['type' => 'pallets', 'product_id' => null, 'qty' => 38],
        ],
    ), $this->clerk);

    $bal = $ledger->partyBalance($this->sha->id, EmptiesLedgerEntry::PARTY_BOTTLER, $this->bottler->id);
    $bottles = collect($bal->components)->firstWhere('type', 'bottle');
    $crates = collect($bal->components)->firstWhere('type', 'crate');
    $pallets = collect($bal->components)->firstWhere('type', 'pallet');

    // +300 cases = +7,200 bottles + 300 crates, plus +4 pallets
    expect($bal->cases[0]['complete_cases'])->toBe(300);
    expect($bottles['qty'])->toBe(7200);
    expect($crates['qty'])->toBe(300);
    expect($pallets['qty'])->toBe(4);

    // Value: 7200*10.00 + 300*150.00 + 4*pallet_deposit
    $palletDeposit = $ledger->currentDeposit($this->palletItemId);
    $expectedEtb = Rounding::money(
        BigDecimal::of('117000.00')->plus(BigDecimal::of($palletDeposit)->multipliedBy(4))
    );
    expect($bal->totalValueEtb)->toBe((string) $expectedEtb);

    // Kofele branch remains completely isolated at 0
    $kofBal = $ledger->partyBalance($this->kof->id, EmptiesLedgerEntry::PARTY_BOTTLER, $this->bottler->id);
    expect($kofBal->totalValueEtb)->toBe('0.00');
});

test('acceptance: customer sells 10 returnable cases and returns 6 good leaving 4 cases at 4 x deposit per case', function (): void {
    /** @var EmptiesServiceContract $svc */
    $svc = app(EmptiesServiceContract::class);

    $depositCharged = $svc->issueWithSale(
        branchId: $this->sha->id,
        customerId: $this->customer->id,
        productLines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        document: $this->dummyDoc,
        documentNo: 'INV-SHA-ACC-01',
        user: $this->clerk,
    );
    expect($depositCharged)->toBe('3900.00'); // 10 * 390.00

    $credit = $svc->creditReturn(
        branchId: $this->sha->id,
        customerId: $this->customer->id,
        countedLines: [['product_id' => $this->emptyCaseId, 'qty_good' => 6]],
        document: $this->dummyDoc,
        documentNo: 'EMP-SHA-ACC-01',
        user: $this->clerk,
    );
    expect($credit)->toBe('2340.00'); // 6 * 390.00

    $bal = $svc->balance($this->sha->id, $this->customer->id);
    expect($bal->cases[0]['complete_cases'])->toBe(4);
    expect($bal->totalValueEtb)->toBe('1560.00'); // 4 * 390.00
    expect(collect($bal->components)->firstWhere('type', 'bottle')['qty'])->toBe(96);
    expect(collect($bal->components)->firstWhere('type', 'crate')['qty'])->toBe(4);
});

test('acceptance: broken and foreign are rejected, damaged follows none/partial/full setting, recount differences stored, and credit blocked before sort', function (): void {
    /** @var EmptiesReceiptServiceContract $receipts */
    $receipts = app(EmptiesReceiptServiceContract::class);
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);

    $modes = [
        'none' => '1500.00',    // 10 good * 150 + 4 damaged * 0
        'partial' => '1800.00', // 10 good * 150 + 4 damaged * 75 (50%)
        'full' => '2100.00',    // 10 good * 150 + 4 damaged * 150 (100%)
    ];

    foreach ($modes as $mode => $expectedCredit) {
        $settings->set('damaged_empties_credit_mode', $mode, $this->sha->id, null, $this->gm->id);

        $receipt = $receipts->createDraft(
            header: [
                'branch_id' => $this->sha->id,
                'reference_type' => EmptiesReceipt::REF_CUSTOMER_DEPOT,
                'party_type' => EmptiesLedgerEntry::PARTY_CUSTOMER,
                'party_id' => $this->customer->id,
            ],
            lines: [
                [
                    'returnable_item_id' => $this->crateItemId,
                    'qty_counted_at_source' => 20,
                ],
            ],
            clerk: $this->clerk,
        );

        // Cannot post before sorting is done
        expect(fn () => $receipts->post($receipt, $this->clerk))->toThrow(DomainException::class);

        $lineId = $receipt->lines->firstOrFail()->id;

        // Warehouse recounts 18 (diff = -2 vs 20 at source): 10 good, 4 damaged, 2 foreign, 2 broken
        $sorted = $receipts->recordWarehouseRecountAndSort($receipt, [[
            'line_id' => $lineId,
            'qty_recounted_at_warehouse' => 18,
            'qty_good' => 10,
            'qty_damaged' => 4,
            'qty_foreign' => 2,
            'qty_broken' => 2,
        ]], $this->clerk);

        $sortedLine = $sorted->lines->firstOrFail();
        expect($sortedLine->count_difference)->toBe(-2);
        expect($sortedLine->qty_foreign)->toBe(2);
        expect($sortedLine->qty_broken)->toBe(2);
        expect($sorted->total_credit_etb)->toBe($expectedCredit);

        // Now posting succeeds
        $posted = $receipts->post($sorted, $this->clerk);
        expect($posted->status)->toBe('posted');
    }
});

test('acceptance: PET sale and walk-in sale create zero empties balance', function (): void {
    /** @var EmptiesServiceContract $svc */
    $svc = app(EmptiesServiceContract::class);

    // PET sale to account customer -> 0.00 deposit, 0 ledger rows
    $petDeposit = $svc->issueWithSale(
        branchId: $this->sha->id,
        customerId: $this->customer->id,
        productLines: [['product_id' => $this->cokePetId, 'qty_cases' => 25]],
        document: $this->dummyDoc,
        documentNo: 'INV-PET-01',
        user: $this->clerk,
    );
    expect($petDeposit)->toBe('0.00');
    expect($svc->balance($this->sha->id, $this->customer->id)->totalValueEtb)->toBe('0.00');

    // Walk-in RGB sale -> deposit returned for invoice, 0 ledger rows
    $walkInDeposit = $svc->issueWithSale(
        branchId: $this->sha->id,
        customerId: null,
        productLines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 3]],
        document: $this->dummyDoc,
        documentNo: 'INV-WALK-01',
        user: $this->clerk,
    );
    expect($walkInDeposit)->toBe('1170.00');
    expect(EmptiesLedgerEntry::withoutGlobalScopes()->where('party_type', EmptiesLedgerEntry::PARTY_CUSTOMER)->count())->toBe(0);
});

test('acceptance: weekly reconciliation under 1% creates no investigation while over 1% opens one for Operations Manager', function (): void {
    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);
    /** @var EmptiesReconciliationServiceContract $recon */
    $recon = app(EmptiesReconciliationServiceContract::class);

    $start = CarbonImmutable::parse('2026-12-07', 'Africa/Addis_Ababa');
    $end = CarbonImmutable::parse('2026-12-13', 'Africa/Addis_Ababa');

    // Opening 1,000 crates
    $ledger->recordComponentMovement(
        branchId: $this->sha->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: 1000,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'opening_balance',
        documentId: 1,
        documentNo: 'OPEN-REC-1',
        user: $this->clerk,
        postedAt: $start->subDay(),
    );

    // Tiny variance of -5 on denominator ~2000 = 0.25% (under 1% threshold) -> NO investigation
    $ledger->recordComponentMovement(
        branchId: $this->sha->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: -5,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'empties_count_adjustment',
        documentId: 2,
        documentNo: 'ADJ-SMALL',
        user: $this->clerk,
        postedAt: $start->addDay(),
    );

    $underRun = $recon->runForBranch($this->sha->id, $start, $end, $this->opsManager);
    expect($underRun->exceeded_threshold)->toBeFalse();
    expect($underRun->investigation_id)->toBeNull();

    // Larger variance of -50 more (total -55 => > 1% threshold) -> OPENS investigation for Operations Manager
    $ledger->recordComponentMovement(
        branchId: $this->sha->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: -50,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'empties_count_adjustment',
        documentId: 3,
        documentNo: 'ADJ-LARGE',
        user: $this->clerk,
        postedAt: $start->addDays(2),
    );

    $overRun = $recon->runForBranch($this->sha->id, $start, $end, $this->opsManager);
    expect($overRun->exceeded_threshold)->toBeTrue();
    expect($overRun->investigation_id)->not->toBeNull();
    $inv = Investigation::withoutGlobalScopes()->find($overRun->investigation_id);
    expect($inv?->owner_id)->toBe($this->opsManager->id);
});

test('acceptance: empties_ledger is strictly immutable at both Eloquent and database trigger levels', function (): void {
    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);

    $entry = $ledger->recordComponentMovement(
        branchId: $this->sha->id,
        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
        partyId: null,
        returnableItemId: $this->crateItemId,
        qtyDelta: 10,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'opening_balance',
        documentId: 50,
        documentNo: 'IMMUT-1',
        user: $this->clerk,
    );

    // Eloquent guards
    expect(fn () => $entry->update(['qty_delta' => 99]))->toThrow(ImmutableDocumentException::class);
    expect(fn () => $entry->delete())->toThrow(ImmutableDocumentException::class);

    // Raw DB triggers
    expect(fn () => DB::table('empties_ledger')->where('id', $entry->id)->update(['qty_delta' => 99]))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('empties_ledger')->where('id', $entry->id)->delete())
        ->toThrow(QueryException::class);
});
