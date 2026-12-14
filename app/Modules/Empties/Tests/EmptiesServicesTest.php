<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\DTOs\BottlerEmptiesMovementDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Services\RealBottlerEmptiesRecorder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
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

    $this->branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->branch->id);

    $clerkRoleId = (int) DB::table('roles')->where('name', 'Empties Clerk')->value('id');
    $managerRoleId = (int) DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');

    $this->clerk = User::factory()->create();
    $this->manager = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->clerk->id, 'role_id' => $clerkRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->manager->id, 'role_id' => $managerRoleId, 'branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->cokePetId = (int) DB::table('products')->where('code', 'COKE-500-PET-12')->value('id');
    $this->emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');

    $this->accountCustomer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->branch->id,
        'code' => 'CUST-EMP-SVC-01',
        'name' => 'Shashemene Account Wholesale',
        'type' => Customer::TYPE_ACCOUNT,
        'credit_limit' => '100000.00',
    ]);

    $this->bottler = Supplier::query()->where('type', Supplier::TYPE_BOTTLER)->firstOrFail();

    // Dummy document model for passing to issueWithSale / creditReturn
    $this->dummyDoc = new class extends Model
    {
        protected $table = 'customers';
    };
    $this->dummyDoc->id = 9001;
    $this->dummyDoc->exists = true;
});

test('issueWithSale increases account customer empties balance and returns exact deposit while PET adds zero', function (): void {
    /** @var EmptiesServiceContract $svc */
    $svc = app(EmptiesServiceContract::class);

    // 10 returnable RGB cases @ 390.00 ETB/case (24*10.00 + 1*150.00) + 5 PET cases @ 0.00
    $deposit = $svc->issueWithSale(
        branchId: $this->branch->id,
        customerId: $this->accountCustomer->id,
        productLines: [
            ['product_id' => $this->cokeRgbId, 'qty_cases' => 10],
            ['product_id' => $this->cokePetId, 'qty_cases' => 5],
        ],
        document: $this->dummyDoc,
        documentNo: 'INV-SHASH-0001',
        user: $this->clerk,
    );

    expect($deposit)->toBe('3900.00');

    $bal = $svc->balance($this->branch->id, $this->accountCustomer->id);
    expect($bal->cases[0]['complete_cases'])->toBe(10);
    expect($bal->totalValueEtb)->toBe('3900.00');
});

test('issueWithSale for walk-in customer returns deposit ETB but creates NO customer balance', function (): void {
    /** @var EmptiesServiceContract $svc */
    $svc = app(EmptiesServiceContract::class);

    $deposit = $svc->issueWithSale(
        branchId: $this->branch->id,
        customerId: null,
        productLines: [
            ['product_id' => $this->cokeRgbId, 'qty_cases' => 4],
        ],
        document: $this->dummyDoc,
        documentNo: 'INV-SHASH-WALK-1',
        user: $this->clerk,
    );

    expect($deposit)->toBe('1560.00');
    expect(EmptiesLedgerEntry::withoutGlobalScopes()->where('party_type', EmptiesLedgerEntry::PARTY_CUSTOMER)->count())->toBe(0);
});

test('creditReturn returns credit ETB, increases depot stock, and reduces account customer balance', function (): void {
    /** @var EmptiesServiceContract $svc */
    $svc = app(EmptiesServiceContract::class);
    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);

    // Account customer starts with 10 cases issued
    $svc->issueWithSale(
        branchId: $this->branch->id,
        customerId: $this->accountCustomer->id,
        productLines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        document: $this->dummyDoc,
        documentNo: 'INV-SHASH-0002',
        user: $this->clerk,
    );

    // Returns 6 good empty cases
    $credit = $svc->creditReturn(
        branchId: $this->branch->id,
        customerId: $this->accountCustomer->id,
        countedLines: [['product_id' => $this->emptyCaseId, 'qty_good' => 6]],
        document: $this->dummyDoc,
        documentNo: 'EMP-RET-0001',
        user: $this->clerk,
    );

    expect($credit)->toBe('2340.00');

    // Customer balance reduced from 10 to 4 cases
    $bal = $svc->balance($this->branch->id, $this->accountCustomer->id);
    expect($bal->cases[0]['complete_cases'])->toBe(4);
    expect($bal->totalValueEtb)->toBe('1560.00');

    // Depot empties stock increased by 6 cases (144 bottles + 6 crates)
    $depot = $ledger->depotStockSummary($this->branch->id);
    $bottles = collect($depot)->firstWhere('type', 'bottle');
    $crates = collect($depot)->firstWhere('type', 'crate');
    expect($bottles['qty'])->toBe(144);
    expect($crates['qty'])->toBe(6);

    // Walk-in return increases depot stock, returns credit ETB, and creates NO walk-in balance
    $walkInCredit = $svc->creditReturn(
        branchId: $this->branch->id,
        customerId: null,
        countedLines: [['product_id' => $this->emptyCaseId, 'qty_good' => 2]],
        document: $this->dummyDoc,
        documentNo: 'EMP-RET-WALK-1',
        user: $this->clerk,
    );

    expect($walkInCredit)->toBe('780.00');
    $depotAfter = $ledger->depotStockSummary($this->branch->id);
    expect(collect($depotAfter)->firstWhere('type', 'crate')['qty'])->toBe(8);
});

test('settleInCash requires manager approval, rejects walk-ins, adjusts balance at current deposit, and writes audit log', function (): void {
    /** @var EmptiesServiceContract $svc */
    $svc = app(EmptiesServiceContract::class);

    // Issue 10 cases to account customer
    $svc->issueWithSale(
        branchId: $this->branch->id,
        customerId: $this->accountCustomer->id,
        productLines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        document: $this->dummyDoc,
        documentNo: 'INV-SHASH-0003',
        user: $this->clerk,
    );

    // Clerk without empties.empties_returns.approve is rejected
    expect(fn () => $svc->settleInCash(
        branchId: $this->branch->id,
        customerId: $this->accountCustomer->id,
        emptyCaseProductId: $this->emptyCaseId,
        casesToSettle: 3,
        direction: 'charge_customer',
        approver: $this->clerk,
    ))->toThrow(AuthorizationException::class);

    // Non-account / walk-in customer rejected
    expect(fn () => $svc->settleInCash(
        branchId: $this->branch->id,
        customerId: 999999,
        emptyCaseProductId: $this->emptyCaseId,
        casesToSettle: 1,
        direction: 'charge_customer',
        approver: $this->manager,
    ))->toThrow(DomainException::class);

    // Manager settles 3 cases in cash (charge_customer)
    $result = $svc->settleInCash(
        branchId: $this->branch->id,
        customerId: $this->accountCustomer->id,
        emptyCaseProductId: $this->emptyCaseId,
        casesToSettle: 3,
        direction: 'charge_customer',
        approver: $this->manager,
        notes: 'Customer lost 3 crates and settled deposit in cash',
    );

    expect($result['settlement_etb'])->toBe('1170.00');
    expect($result['cases_settled'])->toBe(3);
    expect($result['balance_after']->cases[0]['complete_cases'])->toBe(7);
    expect($result['balance_after']->totalValueEtb)->toBe('2730.00');

    // Audit log recorded
    $audit = AuditLog::query()->where('action', 'empties_cash_settlement')->latest('id')->first();
    expect($audit)->not->toBeNull();
    expect($audit->user_id)->toBe($this->manager->id);
    expect($audit->new_values['settlement_etb'])->toBe('1170.00');
});

test('RealBottlerEmptiesRecorder is bound and computes bottler balance owed before + received - returned (+300 example)', function (): void {
    $recorder = app(BottlerEmptiesRecorder::class);
    expect($recorder)->toBeInstanceOf(RealBottlerEmptiesRecorder::class);

    /** @var EmptiesLedgerServiceContract $ledger */
    $ledger = app(EmptiesLedgerServiceContract::class);

    // Opening bottler balance: 500 cases owed before delivery
    $ledger->recordEmptyCaseSkuMovement(
        branchId: $this->branch->id,
        partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
        partyId: $this->bottler->id,
        productId: $this->emptyCaseId,
        casesDelta: 500,
        condition: EmptiesLedgerEntry::CONDITION_GOOD,
        documentType: 'opening_balance',
        documentId: 1,
        documentNo: 'OPEN-BOT-01',
        user: $this->manager,
    );

    // Delivery arrives with 2,100 returnable cases and 1,800 empty cases go back -> net +300 cases
    $summary = $recorder->record(new BottlerEmptiesMovementDTO(
        branchId: $this->branch->id,
        grnId: 501,
        grnNo: 'GRN-SHASH-2026-000501',
        supplierId: $this->bottler->id,
        movementDate: '2026-12-14',
        emptiesReceived: [
            ['type' => 'empty_cases', 'product_id' => $this->emptyCaseId, 'qty' => 2100],
        ],
        emptiesReturned: [
            ['type' => 'empty_cases', 'product_id' => $this->emptyCaseId, 'qty' => 1800],
        ],
    ), $this->clerk);

    expect($summary->netBalanceByType['empty_cases'])->toBe(300);

    // Bottler balance = 500 + 2100 - 1800 = 800 cases (312,000.00 ETB @ 390.00/case)
    $bottlerBal = $ledger->partyBalance($this->branch->id, EmptiesLedgerEntry::PARTY_BOTTLER, $this->bottler->id);
    expect($bottlerBal->cases[0]['complete_cases'])->toBe(800);
    expect($bottlerBal->totalValueEtb)->toBe('312000.00');
});
