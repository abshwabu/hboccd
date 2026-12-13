<?php

use App\Models\User;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Exceptions\SodViolation;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AccessService;
use App\Modules\Core\Services\BranchContext;
use App\Modules\Core\Services\SeparationOfDuties;
use App\Support\Exceptions\ImmutableDocumentException;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
    ]);
});

afterEach(function (): void {
    app(BranchContext::class)->clear();
});

it('enforces SoD Rule 1: PO preparer cannot check or approve, and checker and approver differ (no manager override)', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $owner = User::factory()->create();
    $checker = User::factory()->create();
    $approver = User::factory()->create();

    app(AccessService::class)->assignRole($owner, 'Owner/General Manager', null);
    app(BranchContext::class)->setBranch($sha->id);

    $chain = 'po:SHA-PO-000001';
    $action = SeparationOfDuties::assertAndRecord($owner, SodActions::PO_PREPARE, $chain, $sha);

    expect(fn () => SeparationOfDuties::assert($owner, SodActions::PO_CHECK, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 1');

    expect(fn () => SeparationOfDuties::assert($owner, SodActions::PO_APPROVE, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 1');

    SeparationOfDuties::assertAndRecord($checker, SodActions::PO_CHECK, $chain, $sha);

    expect(fn () => SeparationOfDuties::assert($checker, SodActions::PO_APPROVE, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 1');

    SeparationOfDuties::assertAndRecord($approver, SodActions::PO_APPROVE, $chain, $sha);

    expect(fn () => $action->update(['action_key' => 'tampered']))
        ->toThrow(ImmutableDocumentException::class);

    expect(fn () => $action->delete())
        ->toThrow(ImmutableDocumentException::class);
});

it('enforces SoD Rule 2: PO preparer cannot create GRN except GM-approved unordered receipt', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $preparer = User::factory()->create();
    $gm = User::factory()->create();

    app(AccessService::class)->assignRole($gm, 'Owner/General Manager', null);
    app(BranchContext::class)->setBranch($sha->id);

    $chain = 'po:SHA-PO-000002';
    SeparationOfDuties::assertAndRecord($preparer, SodActions::PO_PREPARE, $chain, $sha);

    expect(fn () => SeparationOfDuties::assert($preparer, SodActions::GRN_CREATE, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 2');

    expect(fn () => SeparationOfDuties::assert($preparer, SodActions::GRN_CREATE, $chain, [
        'unordered_receipt' => true,
    ]))->toThrow(SodViolation::class, 'SoD Rule 2');

    SeparationOfDuties::assertAndRecord($preparer, SodActions::GRN_CREATE, $chain, $sha, [
        'unordered_receipt' => true,
        'gm_approver' => $gm,
    ]);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 3: receiver cannot match/pay supplier invoice and Finance cannot post GRN or stock', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $receiver = User::factory()->create();
    $finance = User::factory()->create();

    app(AccessService::class)->assignRole($finance, 'Finance/Accountant', $sha->id);
    app(BranchContext::class)->setBranch($sha->id);

    $chain = 'po:SHA-PO-000003';
    SeparationOfDuties::assertAndRecord($receiver, SodActions::GRN_POST, $chain, $sha);

    expect(fn () => SeparationOfDuties::assert($receiver, SodActions::SUPPLIER_INVOICE_MATCH, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 3');

    expect(fn () => SeparationOfDuties::assert($receiver, SodActions::SUPPLIER_INVOICE_PAY, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 3');

    expect(fn () => SeparationOfDuties::assert($finance, SodActions::GRN_POST, $chain))
        ->toThrow(SodViolation::class, 'SoD Rule 3');

    expect(fn () => SeparationOfDuties::assert($finance, SodActions::STOCK_MOVEMENT_POST, 'stock:SHA-TRF-1'))
        ->toThrow(SodViolation::class, 'SoD Rule 3');

    SeparationOfDuties::assertAndRecord($finance, SodActions::SUPPLIER_INVOICE_MATCH, $chain, $sha);
    SeparationOfDuties::assertAndRecord($finance, SodActions::SUPPLIER_INVOICE_PAY, $chain, $sha);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 4: payment creator cannot approve the same payment', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $creator = User::factory()->create();
    $approver = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($creator, SodActions::PAYMENT_CREATE, 'pay:1', $sha);

    expect(fn () => SeparationOfDuties::assert($creator, SodActions::PAYMENT_APPROVE, 'pay:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 4');

    SeparationOfDuties::assertAndRecord($approver, SodActions::PAYMENT_APPROVE, 'pay:1', $sha);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 5: picker cannot verify own pick and is never the sole counter', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $picker = User::factory()->create();
    $verifier = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($picker, SodActions::PICK_PERFORM, 'pick:1', $sha);

    expect(fn () => SeparationOfDuties::assert($picker, SodActions::PICK_VERIFY, 'pick:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 5');

    expect(fn () => SeparationOfDuties::assert($picker, SodActions::PICK_COUNT, 'pick:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 5');

    SeparationOfDuties::assertAndRecord($verifier, SodActions::PICK_VERIFY, 'pick:1', $sha);
    SeparationOfDuties::assertAndRecord($picker, SodActions::PICK_COUNT, 'pick:1', $sha, ['co_counter_id' => $verifier->id]);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 6: counter cannot view system qty or post, and requester, approver, and poster differ', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $u1 = User::factory()->create();
    $u2 = User::factory()->create();
    $u3 = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($u1, SodActions::COUNT_PERFORM, 'adj:1', $sha);

    expect(fn () => SeparationOfDuties::assert($u1, SodActions::COUNT_VIEW_SYSTEM_QTY, 'adj:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 6');

    expect(fn () => SeparationOfDuties::assert($u1, SodActions::ADJUSTMENT_POST, 'adj:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 6');

    SeparationOfDuties::assertAndRecord($u1, SodActions::ADJUSTMENT_REQUEST, 'adj:2', $sha);
    expect(fn () => SeparationOfDuties::assert($u1, SodActions::ADJUSTMENT_APPROVE, 'adj:2'))
        ->toThrow(SodViolation::class, 'SoD Rule 6');

    SeparationOfDuties::assertAndRecord($u2, SodActions::ADJUSTMENT_APPROVE, 'adj:2', $sha);
    expect(fn () => SeparationOfDuties::assert($u1, SodActions::ADJUSTMENT_POST, 'adj:2'))
        ->toThrow(SodViolation::class, 'SoD Rule 6');
    expect(fn () => SeparationOfDuties::assert($u2, SodActions::ADJUSTMENT_POST, 'adj:2'))
        ->toThrow(SodViolation::class, 'SoD Rule 6');

    SeparationOfDuties::assertAndRecord($u3, SodActions::ADJUSTMENT_POST, 'adj:2', $sha);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 7: cash collector cannot reconcile and cashier cannot close the day alone', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $cashier = User::factory()->create();
    $verifier = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($cashier, SodActions::CASH_COLLECT, 'cash:1', $sha);
    expect(fn () => SeparationOfDuties::assert($cashier, SodActions::CASH_RECONCILE, 'cash:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 7');
    SeparationOfDuties::assertAndRecord($verifier, SodActions::CASH_RECONCILE, 'cash:1', $sha);

    SeparationOfDuties::assertAndRecord($cashier, SodActions::DAY_CLOSE_INITIATE, 'close:1', $sha);
    expect(fn () => SeparationOfDuties::assert($cashier, SodActions::DAY_CLOSE_VERIFY, 'close:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 7');
    SeparationOfDuties::assertAndRecord($verifier, SodActions::DAY_CLOSE_VERIFY, 'close:1', $sha);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 8: salesman cannot sign as storekeeper or cashier on own settlement', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $salesman = User::factory()->create();
    $storekeeper = User::factory()->create();
    $cashier = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($salesman, SodActions::SETTLEMENT_SALESMAN_SIGN, 'vs:1', $sha);

    expect(fn () => SeparationOfDuties::assert($salesman, SodActions::SETTLEMENT_STOREKEEPER_SIGN, 'vs:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 8');

    expect(fn () => SeparationOfDuties::assert($salesman, SodActions::SETTLEMENT_CASHIER_SIGN, 'vs:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 8');

    SeparationOfDuties::assertAndRecord($storekeeper, SodActions::SETTLEMENT_STOREKEEPER_SIGN, 'vs:1', $sha);
    SeparationOfDuties::assertAndRecord($cashier, SodActions::SETTLEMENT_CASHIER_SIGN, 'vs:1', $sha);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 9: creator of a void or reversal cannot approve it', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $creator = User::factory()->create();
    $approver = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($creator, SodActions::REVERSAL_CREATE, 'rev:1', $sha);

    expect(fn () => SeparationOfDuties::assert($creator, SodActions::REVERSAL_APPROVE, 'rev:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 9');

    SeparationOfDuties::assertAndRecord($approver, SodActions::REVERSAL_APPROVE, 'rev:1', $sha);

    expect(true)->toBeTrue();
});

it('enforces SoD Rule 10: proposer of a price or credit-limit change cannot approve it', function (): void {
    $sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    $proposer = User::factory()->create();
    $approver = User::factory()->create();
    app(BranchContext::class)->setBranch($sha->id);

    SeparationOfDuties::assertAndRecord($proposer, SodActions::PRICE_CHANGE_PROPOSE, 'price:1', $sha);
    expect(fn () => SeparationOfDuties::assert($proposer, SodActions::PRICE_CHANGE_APPROVE, 'price:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 10');
    SeparationOfDuties::assertAndRecord($approver, SodActions::PRICE_CHANGE_APPROVE, 'price:1', $sha);

    SeparationOfDuties::assertAndRecord($proposer, SodActions::CREDIT_LIMIT_PROPOSE, 'credit:1', $sha);
    expect(fn () => SeparationOfDuties::assert($proposer, SodActions::CREDIT_LIMIT_APPROVE, 'credit:1'))
        ->toThrow(SodViolation::class, 'SoD Rule 10');
    SeparationOfDuties::assertAndRecord($approver, SodActions::CREDIT_LIMIT_APPROVE, 'credit:1', $sha);

    expect(true)->toBeTrue();
});
