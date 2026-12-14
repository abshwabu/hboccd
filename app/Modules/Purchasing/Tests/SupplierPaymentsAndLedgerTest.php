<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Events\ClaimCreated;
use App\Modules\Purchasing\Events\PurchaseOrderApproved;
use App\Modules\Purchasing\Events\SupplierInvoiceRegistered;
use App\Modules\Purchasing\Events\SupplierPaymentPaid;
use App\Modules\Purchasing\Filament\Pages\SupplierReconciliationPage;
use App\Modules\Purchasing\Filament\Resources\SupplierPaymentResource;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierLedgerEntry;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Support\Exceptions\ImmutableDocumentException;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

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

it('enforces payable G-H, bank/cheque ref requirement, SoD rules 3 & 4, append-only supplier_ledger, reconciliation, and all 4 domain events', function (): void {
    Event::fake([
        PurchaseOrderApproved::class,
        SupplierInvoiceRegistered::class,
        SupplierPaymentPaid::class,
        ClaimCreated::class,
    ]);

    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $salesRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $preparer = User::factory()->create();
    $checker = User::factory()->create();
    $receiver = User::factory()->create();
    $financeA = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $preparer->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $checker->id, 'role_id' => $salesRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $receiver->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $financeA->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $supplierId = (int) DB::table('suppliers')->where('code', 'EABSC')->value('id');
    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $cboId = (int) DB::table('banks')->where('code', 'CBO')->value('id');
    $bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $shaId,
        'bank_id' => $cboId,
        'account_name' => 'SHA Bottler Payable Account',
        'account_no' => '1000999888',
        'type' => 'company',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. PO approve dispatches PurchaseOrderApproved
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo($shaId, [['product_id' => $cokeId, 'qty_cases' => 100]], $preparer);
    $poService = app(PurchaseOrderServiceContract::class);
    $po = $poService->check($po, $checker);
    $po = $poService->approve($po, $gm);
    Event::assertDispatched(PurchaseOrderApproved::class);

    // Record GRN receipt by $receiver on po:{id} chain so SoD Rule 3 blocks $receiver from paying
    app(SeparationOfDutiesContract::class)->assertAndRecord($receiver, SodActions::GRN_CREATE, "po:{$po->id}", $po);

    // 2. Register & approve invoice -> dispatches SupplierInvoiceRegistered & appends invoice ledger entry
    $invService = app(SupplierInvoiceServiceContract::class);
    $invoice = $invService->register([
        'branch_id' => $shaId,
        'supplier_id' => $supplierId,
        'po_id' => $po->id,
        'invoice_date' => now()->toDateString(),
        'supplier_invoice_no' => 'EABSC-PAY-001',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 100],
    ], $financeA);
    $invoice = $invService->approve($invoice, $financeA);
    Event::assertDispatched(SupplierInvoiceRegistered::class);

    // 3. Create Claim -> dispatches ClaimCreated
    app(ClaimServiceContract::class)->createFromDiscrepancy($shaId, $supplierId, Claim::TYPE_DAMAGE, '500.00', now()->toDateString(), null, $po->id, null, $cokeId, 1, [], $financeA);
    Event::assertDispatched(ClaimCreated::class);

    $payService = app(SupplierPaymentServiceContract::class);

    // Bank/cheque without bank account or ref is rejected
    expect(fn () => $payService->create($invoice, SupplierPayment::METHOD_BANK, null, '', $financeA))
        ->toThrow(InvalidArgumentException::class);

    // SoD Rule 3: receiver cannot pay the supplier invoice
    expect(fn () => $payService->create($invoice, SupplierPayment::METHOD_BANK, $bankAccountId, 'TX-REC-1', $receiver))
        ->toThrow(Exception::class, 'SoD Rule 3');

    // FinanceA creates payment: payable = G - H exact
    $payment = $payService->create($invoice, SupplierPayment::METHOD_BANK, $bankAccountId, 'CBO-TX-2026-01', $financeA);
    expect($payment->amount_paid)->toBe($invoice->total_i)
        ->and($payment->withholding_amount)->toBe($invoice->total_h);

    // SoD Rule 4: creator cannot approve own payment
    expect(fn () => $payService->approve($payment, $financeA))
        ->toThrow(Exception::class, 'SoD Rule 4');

    // GM approves -> markPaid posts payment + WHT to append-only supplier_ledger and dispatches SupplierPaymentPaid
    $payment = $payService->approve($payment, $gm);
    $payment = $payService->markPaid($payment, $gm);
    Event::assertDispatched(SupplierPaymentPaid::class);

    expect($payment->status)->toBe(SupplierPayment::STATUS_PAID)
        ->and($invoice->refresh()->status)->toBe(SupplierInvoice::STATUS_PAID);

    // Append-only supplier_ledger blocks UPDATE & DELETE at Eloquent and DB trigger levels
    $ledgerRow = SupplierLedgerEntry::withoutGlobalScopes()->firstOrFail();
    expect(fn () => $ledgerRow->update(['credit' => '1.00']))->toThrow(ImmutableDocumentException::class)
        ->and(fn () => $ledgerRow->delete())->toThrow(ImmutableDocumentException::class)
        ->and(fn () => DB::table('supplier_ledger')->where('id', $ledgerRow->id)->update(['credit' => '1.00']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('supplier_ledger')->where('id', $ledgerRow->id)->delete())->toThrow(QueryException::class);

    // Monthly reconciliation: invoice credit G minus payment (G-H) minus WHT (H) = 0.00 closing balance!
    $ym = now()->format('Y-m');
    $recon = $payService->reconcileMonth($shaId, $supplierId, $ym, '0.00', $invoice->total_g, '0.00', $invoice->total_g, '0.00');
    expect($recon['ledger']['closing'])->toBe('0.00')
        ->and($recon['differences']['closing'])->toBe('0.00');

    // Filament screens discovered & render
    expect(Filament::getPanel('admin')->getResources())->toContain(SupplierPaymentResource::class)
        ->and(Filament::getPanel('admin')->getPages())->toContain(SupplierReconciliationPage::class);

    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/supplier-payments')
        ->assertOk()
        ->assertSee($payment->payment_no);

    $this->actingAs($gm)->withSession(['core.branch_id' => $shaId])
        ->get('/admin/supplier-reconciliation')
        ->assertOk()
        ->assertSee('Monthly Supplier Reconciliation');
});
