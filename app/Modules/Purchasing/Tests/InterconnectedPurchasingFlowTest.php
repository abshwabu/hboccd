<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Purchasing\Contracts\ReplenishmentSuggesterContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource\Pages\CreateSupplierInvoice;
use App\Modules\Purchasing\Filament\Resources\SupplierPaymentResource;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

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

it('interconnects PO, Gate Log, offloading batches, Supplier Invoice, and Supplier Payment with automatic notifications and zero re-entry', function (): void {
    $shaId = (int) DB::table('branches')->where('code', 'SHA')->value('id');
    app(BranchContextContract::class)->setBranch($shaId);

    $opsRoleId = (int) DB::table('roles')->where('name', 'Operations Manager')->value('id');
    $securityRoleId = (int) DB::table('roles')->where('name', 'Security Officer')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $opsUser = User::factory()->create();
    $security = User::factory()->create();
    $finance = User::factory()->create();
    $gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $opsUser->id, 'role_id' => $opsRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $security->id, 'role_id' => $securityRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $finance->id, 'role_id' => $financeRoleId, 'branch_id' => $shaId, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $cokeId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $cboId = (int) DB::table('banks')->where('code', 'CBO')->value('id');
    $bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $shaId,
        'bank_id' => $cboId,
        'account_name' => 'SHA Bottler Payable Account',
        'account_no' => '1000999777',
        'type' => 'company',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 1. Create a Purchase Order with a Load Number and 20 empties to return
    $po = app(ReplenishmentSuggesterContract::class)->createDraftPo(
        $shaId,
        [['product_id' => $cokeId, 'qty_cases' => 50]],
        $opsUser,
    );
    $po->forceFill(['load_number' => 'LOAD-2026-88'])->save();

    $emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');
    DB::table('purchase_order_empties')->insert([
        'purchase_order_id' => $po->id,
        'empty_case_product_id' => $emptyCaseId,
        'qty' => 20,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 2. Security records Gate Arrival linked to PO (without re-typing load_number)
    $gateService = app(GateLogServiceContract::class);
    $gateLog = $gateService->recordArrival([
        'branch_id' => $shaId,
        'truck_plate' => 'ET-3-88441',
        'driver_name' => 'Abebe Kebede',
        'driver_id_number' => 'DL-99881',
        'po_id' => $po->id,
        'documents_received' => [
            'delivery_note' => true,
            'bottler_invoice' => true,
            'waybill' => false,
        ],
    ], $security);

    // Load number flows automatically from PO -> Gate Log
    expect($gateLog->load_number)->toBe('LOAD-2026-88');

    // Finance and GM automatically receive database notifications with pre-filled Supplier Invoice link
    $financeArrivalNotif = DB::table('notifications')
        ->where('notifiable_id', $finance->id)
        ->latest('created_at')
        ->first();
    expect($financeArrivalNotif)->not->toBeNull();
    $arrivalData = json_decode((string) $financeArrivalNotif->data, true);
    expect($arrivalData['title'])->toContain($gateLog->gate_log_no)
        ->and($arrivalData['actions'][0]['url'])->toContain('/admin/supplier-invoices/create')
        ->and($arrivalData['actions'][0]['url'])->toContain("po_id={$po->id}")
        ->and($arrivalData['actions'][0]['url'])->toContain("gate_log_id={$gateLog->id}");

    expect(DB::table('notifications')->where('notifiable_id', $gm->id)->count())->toBeGreaterThanOrEqual(1);

    // 3. Admit and finish offloading (release) -> batches automatically created with Load Number
    $gateLog = $gateService->admit($gateLog, null, $security);
    $gateService->release($gateLog, $security);

    $batch = DB::table('batches')
        ->where('product_id', $cokeId)
        ->where('batch_code', 'LOAD-2026-88')
        ->first();
    expect($batch)->not->toBeNull();

    // Bottler empties balance automatically recorded: +50 received - 20 returned = +30 net cases
    $bottlerBal = app(EmptiesLedgerServiceContract::class)
        ->partyBalance($shaId, EmptiesLedgerEntry::PARTY_BOTTLER, $po->supplier_id);
    expect($bottlerBal->cases[0]['complete_cases'])->toBe(30);

    // 4. Supplier Invoice pre-fills supplier, load_number, and PO lines automatically (zero re-entry)
    $invoicePrefill = SupplierInvoiceResource::prefillDataFromSource($po->id, $gateLog->id);
    expect($invoicePrefill['supplier_id'])->toBe($po->supplier_id)
        ->and($invoicePrefill['load_number'])->toBe('LOAD-2026-88')
        ->and($invoicePrefill['lines'])->toHaveCount(1)
        ->and($invoicePrefill['lines'][0]['product_id'])->toBe($cokeId)
        ->and($invoicePrefill['lines'][0]['qty_cases'])->toBe(50);

    // 4b. Verify actual Filament Livewire CreateSupplierInvoice form populates the Repeater lines from gate_log_id
    $this->actingAs($finance);
    $livewire = Livewire::withQueryParams(['gate_log_id' => $gateLog->id])
        ->test(CreateSupplierInvoice::class);
    $formLines = array_values((array) $livewire->get('data.lines'));
    expect($formLines)->toHaveCount(1)
        ->and((int) $formLines[0]['product_id'])->toBe($cokeId)
        ->and((int) $formLines[0]['qty_cases'])->toBe(50);

    // 5. Finance registers Supplier Invoice (without PO 3-way block for this test) and GM approves it
    $invoiceService = app(SupplierInvoiceServiceContract::class);
    $invoice = $invoiceService->register([
        'branch_id' => $shaId,
        'supplier_id' => $invoicePrefill['supplier_id'],
        'po_id' => null,
        'invoice_date' => now()->toDateString(),
        'supplier_invoice_no' => 'BOT-2026-8801',
        'load_number' => $invoicePrefill['load_number'],
        'payment_method' => 'bank',
    ], [
        ['product_id' => $cokeId, 'qty_cases' => 50],
    ], $finance);

    $financeNotifsBeforeApprove = DB::table('notifications')->where('notifiable_id', $finance->id)->count();
    $invoice = $invoiceService->approve($invoice, $gm);

    // Finance automatically notified with pre-filled Create Supplier Payment link
    expect(DB::table('notifications')->where('notifiable_id', $finance->id)->count())
        ->toBeGreaterThan($financeNotifsBeforeApprove);

    $paymentReadyNotif = DB::table('notifications')
        ->where('notifiable_id', $finance->id)
        ->get()
        ->map(static fn (object $row): array => json_decode((string) $row->data, true))
        ->first(static fn (array $data): bool => str_contains((string) ($data['actions'][0]['url'] ?? ''), '/admin/supplier-payments/create'));
    expect($paymentReadyNotif)->not->toBeNull()
        ->and($paymentReadyNotif['actions'][0]['url'])->toContain("supplier_invoice_id={$invoice->id}");

    // 6. Supplier Payment pre-fills payable, WHT, and method automatically
    $paymentPrefill = SupplierPaymentResource::prefillDataFromInvoice($invoice->id);
    expect($paymentPrefill['supplier_invoice_id'])->toBe($invoice->id)
        ->and($paymentPrefill['amount_paid'])->toBe($invoice->total_i)
        ->and($paymentPrefill['withholding_amount'])->toBe($invoice->total_h)
        ->and($paymentPrefill['method'])->toBe(SupplierPayment::METHOD_BANK);

    // 7. Finance creates Supplier Payment -> GM (excluding creator) notified for approval
    $gmNotifsBeforePay = DB::table('notifications')->where('notifiable_id', $gm->id)->count();
    $paymentService = app(SupplierPaymentServiceContract::class);
    $payment = $paymentService->create(
        invoice: $invoice,
        method: SupplierPayment::METHOD_BANK,
        bankAccountId: $bankAccountId,
        transactionRef: 'CBO-TX-8801',
        creator: $finance,
    );

    expect(DB::table('notifications')->where('notifiable_id', $gm->id)->count())
        ->toBeGreaterThan($gmNotifsBeforePay);

    // 8. GM approves Payment -> Finance notified to mark paid
    $financeNotifsBeforePayApprove = DB::table('notifications')->where('notifiable_id', $finance->id)->count();
    $paymentService->approve($payment, $gm);

    expect(DB::table('notifications')->where('notifiable_id', $finance->id)->count())
        ->toBeGreaterThan($financeNotifsBeforePayApprove);
});
