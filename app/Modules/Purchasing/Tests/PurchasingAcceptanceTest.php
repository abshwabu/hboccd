<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Contracts\ThreeWayMatcherContract;
use App\Modules\Purchasing\Jobs\NotifyExpiringClaimsJob;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierLedgerEntry;
use App\Modules\Purchasing\Models\SupplierPayment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        DocumentSequenceSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
    ]);
});

/**
 * Helper to create a user with a named role in the given branch (or global if null).
 */
function makePurchasingActor(string $roleName, ?int $branchId): User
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

it('1. computes PO totals from Module 02 price components and enforces permission and reason on price override', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $preparer = makePurchasingActor('Operations Manager', $shaId);
    $storekeeper = makePurchasingActor('Storekeeper', $shaId);
    $gm = makePurchasingActor('Owner/General Manager', null);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
        ['product_id' => $fantaId, 'qty_cases' => 50],
    ], $preparer);

    $poService = app(PurchaseOrderServiceContract::class);
    $po = $poService->recalculateTotals($po);

    // 100 Coke + 50 Fanta computed from Module 02 price components (4-decimal half-up rounding)
    expect($po->total_incl_vat)->toBe('105750.01')
        ->and($po->lines)->toHaveCount(2);

    $cokeLine = $po->lines->firstWhere('product_id', $cokeId);
    expect($cokeLine)->not->toBeNull();

    // Unauthorized role cannot override price
    expect(fn () => $poService->overrideLinePrice($cokeLine, '450.0000', 'Bottler promo', $storekeeper))
        ->toThrow(AuthorizationException::class);

    // Authorized role without reason is rejected
    expect(fn () => $poService->overrideLinePrice($cokeLine, '450.0000', '   ', $gm))
        ->toThrow(InvalidArgumentException::class);

    // Authorized role with reason succeeds and recalculates PO totals
    $beforeTotal = $po->total_incl_vat;
    $updatedLine = $poService->overrideLinePrice($cokeLine, '450.0000', 'Confirmed bottler price adjustment memo #42', $gm);

    expect($updatedLine->unit_price)->toBe('450.0000')
        ->and($updatedLine->price_override_reason)->toBe('Confirmed bottler price adjustment memo #42')
        ->and($updatedLine->price_overridden_by)->toBe($gm->id)
        ->and($po->refresh()->total_incl_vat)->not->toBe($beforeTotal);
});

it('2. enforces SoD on PO prepare/check/approve, large_order_value GM threshold, and payment create/approve', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $preparer = makePurchasingActor('Operations Manager', $shaId);
    $checker = makePurchasingActor('Sales Manager', $shaId);
    $secondOps = makePurchasingActor('Operations Manager', $shaId);
    $finance = makePurchasingActor('Finance/Accountant', $shaId);
    $gm = makePurchasingActor('Owner/General Manager', null);

    // Set threshold below PO value (~70,500 ETB)
    app(SettingsContract::class)->set('large_order_value', '50000.00', $shaId, '2026-01-01', $gm->id);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $cboId = (int) DB::table('banks')->where('code', 'CBO')->value('id');
    $bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $shaId,
        'bank_id' => $cboId,
        'account_name' => 'SHA Bottler Account',
        'account_no' => '1000555666',
        'type' => 'company',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $preparer);

    $poService = app(PurchaseOrderServiceContract::class);

    // Preparer cannot check own PO (SoD Rule 1)
    expect(fn () => $poService->check($po, $preparer))
        ->toThrow(Exception::class, 'SoD Rule 1');

    // Checker checks PO -> flagged as requiring GM approval (> 50,000 ETB)
    $po = $poService->check($po, $checker);
    expect($po->status)->toBe(PurchaseOrder::STATUS_CHECKED)
        ->and($po->requires_gm_approval)->toBeTrue();

    // Checker cannot approve PO (SoD Rule 1 / GM threshold)
    expect(fn () => $poService->approve($po, $checker))
        ->toThrow(Exception::class);

    // Non-GM approver (second Operations Manager) cannot approve above large_order_value threshold
    expect(fn () => $poService->approve($po, $secondOps))
        ->toThrow(AuthorizationException::class);

    // GM approves PO above threshold
    $po = $poService->approve($po, $gm);
    expect($po->status)->toBe(PurchaseOrder::STATUS_APPROVED);

    // Register & approve supplier invoice, then test payment SoD Rule 4
    $invService = app(SupplierInvoiceServiceContract::class);
    $invoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'po_id' => $po->id,
        'invoice_date' => '2026-06-01',
        'supplier_invoice_no' => 'EABSC-SOD-001',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $finance);
    $invoice = $invService->approve($invoice, $finance);

    $payService = app(SupplierPaymentServiceContract::class);
    $payment = $payService->create($invoice, SupplierPayment::METHOD_BANK, $bankAccountId, 'CBO-SOD-1', $finance);

    // Payment creator cannot approve own payment (SoD Rule 4)
    expect(fn () => $payService->approve($payment, $finance))
        ->toThrow(Exception::class, 'SoD Rule 4');

    // Different authorized approver succeeds
    $payment = $payService->approve($payment, $gm);
    expect($payment->status)->toBe(SupplierPayment::STATUS_APPROVED);
});

it('3. computes exact Procedures Document bottler invoice (1,448,720.71), stores typed and computed values, and enforces price difference tolerance', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $finance = makePurchasingActor('Finance/Accountant', $shaId);
    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    // Tolerance = 1.00 ETB: a 0.03 line difference passes without acknowledgement, a 50.00 difference requires a reason
    app(SettingsContract::class)->set('tolerance_price_difference', '1.00', $shaId, '2026-01-01', $finance->id);

    $invService = app(SupplierInvoiceServiceContract::class);

    // Exact Procedures Document invoice: 1,650 Coke (716,817.44) + 450 Fanta (195,495.67), 70.00/case service charge
    $withinToleranceInvoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'invoice_date' => '2026-06-01',
        'supplier_invoice_no' => 'EABSC-PROC-001',
        'bottler_totals' => ['i' => '1448720.71'],
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 1650, 'bottler_line_total' => '716817.44'],
        ['product_id' => $fantaId, 'qty_cases' => 450, 'bottler_line_total' => '195495.67'],
    ], $finance);

    expect($withinToleranceInvoice->total_a)->toBe('912313.11')
        ->and($withinToleranceInvoice->total_b)->toBe('228078.28')
        ->and($withinToleranceInvoice->total_c)->toBe('0.00')
        ->and($withinToleranceInvoice->total_d)->toBe('147000.00')
        ->and($withinToleranceInvoice->total_e)->toBe('1287391.39')
        ->and($withinToleranceInvoice->total_f)->toBe('193108.71')
        ->and($withinToleranceInvoice->total_g)->toBe('1480500.10')
        ->and($withinToleranceInvoice->total_h)->toBe('31779.39')
        ->and($withinToleranceInvoice->total_i)->toBe('1448720.71')
        ->and($withinToleranceInvoice->bottler_totals)->toBe(['i' => '1448720.71'])
        ->and($withinToleranceInvoice->max_difference_amount)->toBe('0.03')
        ->and($withinToleranceInvoice->requires_difference_ack)->toBeFalse();

    // Verify both typed and recomputed values are persisted on lines
    $cokeLine = $withinToleranceInvoice->lines->firstWhere('product_id', $cokeId);
    expect($cokeLine)->not->toBeNull()
        ->and($cokeLine->bottler_line_total)->toBe('716817.44')
        ->and($cokeLine->recomputed_line_total)->not->toBeNull();

    // 0.03 difference is within 1.00 tolerance -> approves directly without acknowledgement
    $withinToleranceInvoice = $invService->approve($withinToleranceInvoice, $finance);
    expect($withinToleranceInvoice->status)->toBe(SupplierInvoice::STATUS_APPROVED);

    // 50.00 difference above 1.00 tolerance -> blocks approval until Finance supplies a reason
    $aboveToleranceInvoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'invoice_date' => '2026-06-02',
        'supplier_invoice_no' => 'EABSC-PROC-002',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 1650, 'bottler_line_total' => '716867.44'],
        ['product_id' => $fantaId, 'qty_cases' => 450, 'bottler_line_total' => '195495.67'],
    ], $finance);

    expect($aboveToleranceInvoice->requires_difference_ack)->toBeTrue()
        ->and($aboveToleranceInvoice->hasUnacknowledgedDifference())->toBeTrue();

    expect(fn () => $invService->approve($aboveToleranceInvoice, $finance))
        ->toThrow(DomainException::class);

    expect(fn () => $invService->acknowledgeDifference($aboveToleranceInvoice, '', $finance))
        ->toThrow(InvalidArgumentException::class);

    $aboveToleranceInvoice = $invService->acknowledgeDifference(
        $aboveToleranceInvoice,
        'Bottler surcharge confirmed by EABSC credit desk',
        $finance,
    );

    $aboveToleranceInvoice = $invService->approve($aboveToleranceInvoice, $finance);
    expect($aboveToleranceInvoice->status)->toBe(SupplierInvoice::STATUS_APPROVED);
});

it('4. detects two 3-way match mismatches (1,650 vs 1,644 and 450 vs 446) and blocks approval until claims exist for both SKUs', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $buyer = makePurchasingActor('Owner/General Manager', null);
    $finance = makePurchasingActor('Finance/Accountant', $shaId);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');

    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 1650],
        ['product_id' => $fantaId, 'qty_cases' => 450],
    ], $buyer);

    // GRN accepted: 1,644 Coke (6 short) and 446 Fanta (4 short)
    app()->instance(GoodsReceivedLookup::class, new class($cokeId, $fantaId) implements GoodsReceivedLookup
    {
        public function __construct(
            private readonly int $cokeId,
            private readonly int $fantaId,
        ) {}

        public function acceptedQuantities(int $poId): array
        {
            return [
                $this->cokeId => 1644,
                $this->fantaId => 446,
            ];
        }

        public function discrepancies(int $grnId): array
        {
            return [];
        }
    });

    $invService = app(SupplierInvoiceServiceContract::class);
    $invoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'po_id' => $po->id,
        'invoice_date' => '2026-06-01',
        'supplier_invoice_no' => 'EABSC-MATCH-001',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 1650],
        ['product_id' => $fantaId, 'qty_cases' => 450],
    ], $finance);

    $matcher = app(ThreeWayMatcherContract::class);
    $initialEval = $matcher->evaluate($invoice);
    $unresolvedInitial = array_values(array_filter(
        $initialEval->lines,
        static fn (array $line): bool => $line['variance_cases'] !== 0 && ! $line['covered_by_claim_or_credit'],
    ));

    expect($initialEval->isMatched)->toBeFalse()
        ->and($initialEval->hasUnresolvedMismatch)->toBeTrue()
        ->and($unresolvedInitial)->toHaveCount(2);

    // Blocked with 2 unresolved mismatches
    expect(fn () => $invService->approve($invoice, $finance))
        ->toThrow(DomainException::class);

    // Create claim for ONLY Coke (6 cases) -> Fanta (4 cases) still unresolved, approval still blocked!
    $claimService = app(ClaimServiceContract::class);
    $claimService->createFromDiscrepancy(
        branchId: $shaId,
        supplierId: $supplierId,
        claimType: Claim::TYPE_SHORTAGE,
        amount: '4230.00',
        deliveryDate: '2026-06-01',
        grnId: 101,
        poId: $po->id,
        supplierInvoiceId: $invoice->id,
        productId: $cokeId,
        qtyCases: 6,
        batchCodes: ['LOT-C-1'],
        user: $buyer,
    );

    $partialEval = $matcher->evaluate($invoice);
    $unresolvedPartial = array_values(array_filter(
        $partialEval->lines,
        static fn (array $line): bool => $line['variance_cases'] !== 0 && ! $line['covered_by_claim_or_credit'],
    ));
    expect($partialEval->isMatched)->toBeFalse()
        ->and($partialEval->hasUnresolvedMismatch)->toBeTrue()
        ->and($unresolvedPartial)->toHaveCount(1);

    expect(fn () => $invService->approve($invoice, $finance))
        ->toThrow(DomainException::class);

    // Create claim for Fanta (4 cases) -> both mismatches resolved, match & approval succeed!
    $claimService->createFromDiscrepancy(
        branchId: $shaId,
        supplierId: $supplierId,
        claimType: Claim::TYPE_SHORTAGE,
        amount: '2820.00',
        deliveryDate: '2026-06-01',
        grnId: 101,
        poId: $po->id,
        supplierInvoiceId: $invoice->id,
        productId: $fantaId,
        qtyCases: 4,
        batchCodes: ['LOT-F-1'],
        user: $buyer,
    );

    $finalEval = $matcher->match($invoice, $finance);
    expect($finalEval->isMatched)->toBeTrue()
        ->and($invoice->refresh()->status)->toBe(SupplierInvoice::STATUS_MATCHED);

    $invoice = $invService->approve($invoice, $finance);
    expect($invoice->status)->toBe(SupplierInvoice::STATUS_APPROVED);
});

it('5. fires claim deadline notification N days before the deadline and stays quiet outside the window', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $finance = makePurchasingActor('Finance/Accountant', $shaId);
    $gm = makePurchasingActor('Owner/General Manager', null);
    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    // Default claim_period_days = 7 -> delivery 2026-06-01 => deadline 2026-06-08
    $claim = app(ClaimServiceContract::class)->createFromDiscrepancy(
        branchId: $shaId,
        supplierId: $supplierId,
        claimType: Claim::TYPE_DAMAGE,
        amount: '1410.00',
        deliveryDate: '2026-06-01',
        grnId: null,
        poId: null,
        supplierInvoiceId: null,
        productId: $cokeId,
        qtyCases: 2,
        batchCodes: ['LOT-DMG-1'],
        user: $gm,
    );
    expect($claim->deadline->toDateString())->toBe('2026-06-08');

    // 7 days before deadline (outside N=3 window) -> no notification
    (new NotifyExpiringClaimsJob(daysBeforeDeadline: 3, asOfDate: '2026-06-01'))
        ->handle(app(NotificationServiceContract::class));
    expect(DB::table('notifications')->count())->toBe(0);

    // Exactly N=3 days before deadline (2026-06-05) -> notification fires to Finance & GM
    (new NotifyExpiringClaimsJob(daysBeforeDeadline: 3, asOfDate: '2026-06-05'))
        ->handle(app(NotificationServiceContract::class));

    expect(DB::table('notifications')->where('notifiable_id', $finance->id)->count())->toBe(1)
        ->and(DB::table('notifications')->where('notifiable_id', $gm->id)->count())->toBe(1);
});

it('6. completes the full manager purchasing lifecycle and balances supplier_ledger to 0.00 across invoice, credit note, payment, and withholding', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $preparer = makePurchasingActor('Operations Manager', $shaId);
    $checker = makePurchasingActor('Sales Manager', $shaId);
    $finance = makePurchasingActor('Finance/Accountant', $shaId);
    $gm = makePurchasingActor('Owner/General Manager', null);

    app(SettingsContract::class)->set('tolerance_price_difference', '1.00', $shaId, '2026-01-01', $gm->id);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $fantaId = (int) DB::table('products')->where('code', 'FANTA-300-CR-24RB')->value('id');
    $cboId = (int) DB::table('banks')->where('code', 'CBO')->value('id');
    $bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $shaId,
        'bank_id' => $cboId,
        'account_name' => 'SHA Main EABSC Account',
        'account_no' => '1000777888',
        'type' => 'company',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Create, check, and approve PO (1,650 Coke + 450 Fanta)
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 1650],
        ['product_id' => $fantaId, 'qty_cases' => 450],
    ], $preparer);

    $poService = app(PurchaseOrderServiceContract::class);
    $po = $poService->check($po, $checker);
    $po = $poService->approve($po, $gm);

    // 2. GRN reports 1,644 Coke and 446 Fanta accepted
    app()->instance(GoodsReceivedLookup::class, new class($cokeId, $fantaId) implements GoodsReceivedLookup
    {
        public function __construct(private readonly int $cokeId, private readonly int $fantaId) {}

        public function acceptedQuantities(int $poId): array
        {
            return [$this->cokeId => 1644, $this->fantaId => 446];
        }

        public function discrepancies(int $grnId): array
        {
            return [];
        }
    });

    // 3. Register bottler invoice with exact Procedures Document figures
    $today = now('Africa/Addis_Ababa')->toDateString();
    $invService = app(SupplierInvoiceServiceContract::class);
    $invoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'po_id' => $po->id,
        'invoice_date' => $today,
        'supplier_invoice_no' => 'EABSC-E2E-001',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 1650, 'bottler_line_total' => '716817.44'],
        ['product_id' => $fantaId, 'qty_cases' => 450, 'bottler_line_total' => '195495.67'],
    ], $finance);

    expect($invoice->total_g)->toBe('1480500.10')
        ->and($invoice->total_h)->toBe('31779.39')
        ->and($invoice->total_i)->toBe('1448720.71');

    // 4. Resolve both mismatches via claims, match, and approve invoice
    $claimService = app(ClaimServiceContract::class);
    $claimCoke = $claimService->createFromDiscrepancy(
        $shaId, $supplierId, Claim::TYPE_SHORTAGE, '4230.00', $today, 201, $po->id, $invoice->id, $cokeId, 6, ['LOT-C'], $preparer
    );
    $claimService->createFromDiscrepancy(
        $shaId, $supplierId, Claim::TYPE_SHORTAGE, '2820.00', $today, 201, $po->id, $invoice->id, $fantaId, 4, ['LOT-F'], $preparer
    );

    $invoice = $invService->approve($invoice, $finance);
    expect($invoice->status)->toBe(SupplierInvoice::STATUS_APPROVED);

    // 5. Record bottler credit note (7,050.00) applied to this invoice -> posts debit to supplier_ledger
    $claimService->recordCreditNote(
        branchId: $shaId,
        supplierId: $supplierId,
        creditNoteNo: 'CN-E2E-001',
        amount: '7050.00',
        creditDate: $today,
        appliedToInvoiceId: $invoice->id,
        claimId: $claimCoke->id,
        user: $finance,
    );

    // 6. Create, approve, and mark paid supplier payment -> payable = G - H - CN = 1,448,720.71 - 7,050.00 = 1,441,670.71
    $payService = app(SupplierPaymentServiceContract::class);
    $payment = $payService->create($invoice, SupplierPayment::METHOD_BANK, $bankAccountId, 'CBO-E2E-99', $finance);
    expect($payment->amount_paid)->toBe('1441670.71')
        ->and($payment->withholding_amount)->toBe('31779.39');

    $payment = $payService->approve($payment, $gm);
    $payment = $payService->markPaid($payment, $gm);

    // 7. Verify all 4 ledger entry types and exact 0.00 closing balance
    $entries = SupplierLedgerEntry::withoutGlobalScopes()
        ->where('branch_id', $shaId)
        ->where('supplier_id', $supplierId)
        ->get()
        ->keyBy('entry_type');

    expect($entries->get(SupplierLedgerEntry::TYPE_INVOICE)?->credit)->toBe('1480500.10')
        ->and($entries->get(SupplierLedgerEntry::TYPE_CREDIT_NOTE)?->debit)->toBe('7050.00')
        ->and($entries->get(SupplierLedgerEntry::TYPE_PAYMENT)?->debit)->toBe('1441670.71')
        ->and($entries->get(SupplierLedgerEntry::TYPE_WITHHOLDING)?->debit)->toBe('31779.39');

    $ym = now('Africa/Addis_Ababa')->format('Y-m');
    $recon = $payService->reconcileMonth(
        branchId: $shaId,
        supplierId: $supplierId,
        yearMonth: $ym,
        statementOpening: '0.00',
        statementInvoices: '1480500.10',
        statementCredits: '7050.00',
        statementPayments: '1473450.10',
        statementClosing: '0.00',
    );

    expect($recon['ledger']['invoices'])->toBe('1480500.10')
        ->and($recon['ledger']['credits'])->toBe('7050.00')
        ->and($recon['ledger']['payments_and_withholding'])->toBe('1473450.10')
        ->and($recon['ledger']['closing'])->toBe('0.00')
        ->and($recon['differences']['closing'])->toBe('0.00');
});
