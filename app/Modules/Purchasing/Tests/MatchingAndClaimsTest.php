<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Contracts\ThreeWayMatcherContract;
use App\Modules\Purchasing\Filament\Resources\ClaimResource;
use App\Modules\Purchasing\Filament\Resources\CreditNoteResource;
use App\Modules\Purchasing\Jobs\NotifyExpiringClaimsJob;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Facades\Filament;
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

it('blocks invoice approval on 3-way mismatch until closed by a claim or credit note, and notifies before claim deadline', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $ownerRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $finance = User::factory()->create();
    $buyer = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $finance->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $buyer->id, 'role_id' => $ownerRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');

    // PO for 100 cases
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $buyer);

    // Simulate Module 06 (Receiving) reporting only 95 accepted cases (5 cases short)
    app()->instance(GoodsReceivedLookup::class, new class($cokeId) implements GoodsReceivedLookup
    {
        public function __construct(private readonly int $productId) {}

        public function acceptedQuantities(int $poId): array
        {
            return [$this->productId => 95];
        }

        public function discrepancies(int $grnId): array
        {
            return [];
        }
    });

    // Bottler invoices 100 cases (5 cases above accepted GRN qty)
    $invService = app(SupplierInvoiceServiceContract::class);
    $invoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'po_id' => $po->id,
        'invoice_date' => '2026-06-01',
        'supplier_invoice_no' => 'EABSC-SHORT-01',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $finance);

    $matcher = app(ThreeWayMatcherContract::class);

    // 3-way match fails and invoice approval is blocked due to 5-case shortage
    expect(fn () => $matcher->match($invoice, $finance))->toThrow(DomainException::class)
        ->and(fn () => $invService->approve($invoice, $finance))->toThrow(DomainException::class);

    // Module 06 calls ClaimService::createFromDiscrepancy() for the 5 missing cases
    $claimService = app(ClaimServiceContract::class);
    $claim = $claimService->createFromDiscrepancy(
        branchId: $shaId,
        supplierId: $supplierId,
        claimType: Claim::TYPE_SHORTAGE,
        amount: '3525.00',
        deliveryDate: '2026-06-01',
        grnId: 77,
        poId: $po->id,
        supplierInvoiceId: $invoice->id,
        productId: $cokeId,
        qtyCases: 5,
        batchCodes: ['LOT-SHORT-1'],
        user: $buyer,
    );

    expect($claim->claim_no)->toStartWith('SHA-CLM-')
        ->and($claim->deadline->toDateString())->toBe('2026-06-08')
        ->and($claim->status)->toBe(Claim::STATUS_OPEN);

    // Scheduled deadline notification job fires 2 days before deadline (2026-06-06)
    (new NotifyExpiringClaimsJob(daysBeforeDeadline: 3, asOfDate: '2026-06-06'))
        ->handle(app(NotificationServiceContract::class));
    expect(DB::table('notifications')->where('notifiable_id', $finance->id)->count())->toBeGreaterThanOrEqual(1);

    // Claim closes the mismatch -> 3-way match succeeds and invoice can be approved!
    $matchResult = $matcher->match($invoice, $finance);
    expect($matchResult->isMatched)->toBeTrue()
        ->and($invoice->refresh()->status)->toBe(SupplierInvoice::STATUS_MATCHED);

    $invoice = $invService->approve($invoice, $finance);
    expect($invoice->status)->toBe(SupplierInvoice::STATUS_APPROVED);

    // Record credit note against claim -> claim transitions to credited
    $cn = $claimService->recordCreditNote(
        branchId: $shaId,
        supplierId: $supplierId,
        creditNoteNo: 'CN-EABSC-55',
        amount: '3525.00',
        creditDate: '2026-06-05',
        appliedToInvoiceId: $invoice->id,
        claimId: $claim->id,
        user: $finance,
    );

    expect($cn->amount)->toBe('3525.00')
        ->and($claim->refresh()->status)->toBe(Claim::STATUS_CREDITED);

    // Filament resources discovered & render
    expect(Filament::getPanel('admin')->getResources())
        ->toContain(ClaimResource::class)
        ->toContain(CreditNoteResource::class);

    $this->actingAs($finance)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/claims')
        ->assertOk()
        ->assertSee($claim->claim_no);

    $this->actingAs($finance)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/credit-notes')
        ->assertOk()
        ->assertSee('CN-EABSC-55');
});
