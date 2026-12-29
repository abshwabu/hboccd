<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\Branch;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Sales\Filament\Pages\BankConfirmationQueuePage;
use App\Modules\Sales\Filament\Pages\CashierPosPage;
use App\Modules\Sales\Filament\Resources\DayClosingResource;
use App\Modules\Sales\Filament\Resources\SalesInvoiceResource;
use App\Modules\Sales\Filament\Resources\SalesOrderResource;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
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
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $salesMgrRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');

    $this->clerk = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->finance = User::factory()->create();
    $this->salesManager = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->clerk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->salesManager->id, 'role_id' => $salesMgrRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
    ]);
});

test('Filament sales screens enforce role-based access and Finance bank queue confirms payments', function (): void {
    $this->actingAs($this->clerk);
    expect(SalesOrderResource::canAccess())->toBeTrue();
    expect(SalesInvoiceResource::canAccess())->toBeTrue();
    expect(BankConfirmationQueuePage::canAccess())->toBeFalse();

    $this->actingAs($this->cashier);
    expect(CashierPosPage::canAccess())->toBeTrue();
    expect(DayClosingResource::canAccess())->toBeTrue();

    $this->actingAs($this->finance);
    expect(BankConfirmationQueuePage::canAccess())->toBeTrue();

    $bankId = (int) DB::table('banks')->value('id');
    $bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'Shashemene Collection',
        'account_no' => '1000999888',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $invoice = SalesInvoice::withoutGlobalScopes()->create([
        'invoice_no' => 'INV-SHA-BANK-01',
        'branch_id' => $this->sha->id,
        'channel' => SalesInvoice::CHANNEL_DEPOT,
        'status' => SalesInvoice::STATUS_DRAFT,
        'goods_pre_vat' => '3913.04',
        'vat_total' => '586.96',
        'goods_incl_vat' => '4500.00',
        'deposit_total' => '0.00',
        'empties_credit_total' => '0.00',
        'net_due' => '4500.00',
    ]);

    $payment = Payment::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'payment_no' => 'RCP-SHA-BANK-01',
        'invoice_id' => $invoice->id,
        'method' => Payment::METHOD_BANK,
        'bank_account_id' => $bankAccountId,
        'transaction_ref' => 'CBE-QUEUE-77',
        'receipt_photo' => 'sales-payments/receipts/test-slip.jpg',
        'amount' => '4500.00',
        'status' => Payment::STATUS_UNCONFIRMED,
        'received_by' => $this->cashier->id,
    ]);

    expect($payment->receipt_photo)->toBe('sales-payments/receipts/test-slip.jpg');

    $page = new BankConfirmationQueuePage;
    $page->confirmPayment($payment->id);

    expect($payment->refresh()->status)->toBe(Payment::STATUS_CONFIRMED);
    expect($payment->confirmed_by)->toBe($this->finance->id);
    expect($invoice->refresh()->status)->toBe(SalesInvoice::STATUS_POSTED);

    $stmtLine = DB::table('bank_statement_lines')
        ->where('branch_id', $this->sha->id)
        ->where('bank_account_id', $bankAccountId)
        ->where('reference', 'CBE-QUEUE-77')
        ->first();
    expect($stmtLine)->not->toBeNull();
    expect((float) $stmtLine->credit)->toBe(4500.0);
    expect((float) $stmtLine->debit)->toBe(0.0);
    expect($stmtLine->status)->toBe('matched');
});

test('SalesInvoice and GatePass expose Printable contract payloads', function (): void {
    $invoice = SalesInvoice::withoutGlobalScopes()->create([
        'invoice_no' => 'INV-PRINT-01',
        'branch_id' => $this->sha->id,
        'channel' => SalesInvoice::CHANNEL_DEPOT,
        'fs_number' => 'FS-PRINT-99',
        'status' => SalesInvoice::STATUS_DRAFT,
        'goods_pre_vat' => '1000.00',
        'vat_total' => '150.00',
        'goods_incl_vat' => '1150.00',
        'deposit_total' => '390.00',
        'empties_credit_total' => '0.00',
        'net_due' => '1540.00',
    ]);

    expect($invoice)->toBeInstanceOf(Printable::class);
    expect($invoice->printTemplate())->toBe('sales.invoice');
    expect($invoice->toPrintData()['fs_number'])->toBe('FS-PRINT-99');
    expect($invoice->toPrintData()['net_due'])->toBe('1540.00');

    $pass = GatePass::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'pass_no' => 'GP-PRINT-01',
        'sales_invoice_id' => $invoice->id,
        'vehicle_plate' => 'AA-3-77889',
        'status' => GatePass::STATUS_ISSUED,
        'issued_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
    ]);

    expect($pass)->toBeInstanceOf(Printable::class);
    expect($pass->printTemplate())->toBe('sales.gate-pass');
    expect($pass->toPrintData()['pass_no'])->toBe('GP-PRINT-01');
    expect($pass->toPrintData()['vehicle_plate'])->toBe('AA-3-77889');
});

test('CashierPosPage enforces 3-step product -> customer -> payment workflow', function (): void {
    $this->actingAs($this->cashier);

    $product = DB::table('products')->where('status', 'active')->first(['id', 'units_per_case']);
    expect($product)->not->toBeNull();
    $productId = (int) $product->id;
    $upc = max(1, (int) $product->units_per_case);

    $pos = new CashierPosPage;
    expect($pos->step)->toBe(1);

    // Cannot add an out-of-stock product
    $pos->addToCart($productId);
    expect($pos->cart)->toBeEmpty();

    // Seed 2 cases of available stock for this product in the active branch
    $zoneId = (int) DB::table('zones')->insertGetId([
        'branch_id' => $this->sha->id,
        'code' => 'Z-POS',
        'name' => 'POS Zone',
        'type' => 'main',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $locationId = (int) DB::table('locations')->insertGetId([
        'branch_id' => $this->sha->id,
        'zone_id' => $zoneId,
        'code' => 'LOC-POS-1',
        'status' => 'active',
        'pick_priority' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $batchId = (int) DB::table('batches')->insertGetId([
        'product_id' => $productId,
        'batch_code' => 'LOAD-POS-1',
        'production_date' => now()->toDateString(),
        'expiry_date' => now()->addMonths(6)->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('stock_balances')->insert([
        'branch_id' => $this->sha->id,
        'product_id' => $productId,
        'batch_id' => $batchId,
        'location_id' => $locationId,
        'status' => 'available',
        'quantity_units' => 2 * $upc,
        'updated_at' => now(),
    ]);

    // Cannot advance to Step 2 with empty cart
    $pos->goToStep(2);
    expect($pos->step)->toBe(1);

    // Step 1: Add product to cart (capped at 2 available cases), adjust qty, then advance to Step 2
    $pos->addToCart($productId);
    $pos->addToCart($productId);
    $pos->addToCart($productId);
    expect($pos->cart[$productId])->toBe(2);

    $pos->decrementCart($productId);
    expect($pos->cart[$productId])->toBe(1);

    $pos->goToStep(2);
    expect($pos->step)->toBe(2);

    // Cannot advance to Step 3 without customer or walk-in ID
    $pos->customerType = 'walk_in';
    $pos->walkInIdNumber = '';
    $pos->goToStep(3);
    expect($pos->step)->toBe(2);

    // Step 2: Enter walk-in customer ID -> advance to Step 3 with net due prefilled
    $pos->walkInName = 'Walk-in Buyer';
    $pos->walkInIdNumber = 'ID-POS-5544';
    $pos->goToStep(3);
    expect($pos->step)->toBe(3);
    expect($pos->amountPaid)->not->toBe('');

    // Verify view data queries (products, customers with license_no, invoices, bank accounts) execute cleanly
    $reflection = new ReflectionMethod($pos, 'getViewData');
    $viewData = $reflection->invoke($pos);
    expect($viewData)->toHaveKeys(['products', 'customers', 'invoices', 'cartItems', 'cartTotals']);
});

test('CashierPosPage quickAddCustomer modal creates customer in active branch, selects it, and advances to payment', function (): void {
    $this->actingAs($this->cashier);

    $product = DB::table('products')->where('status', 'active')->first(['id', 'units_per_case']);
    $productId = (int) $product->id;
    $upc = max(1, (int) $product->units_per_case);

    $zoneId = (int) DB::table('zones')->insertGetId([
        'branch_id' => $this->sha->id,
        'code' => 'Z-QC',
        'name' => 'Quick Cust Zone',
        'type' => 'main',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $locationId = (int) DB::table('locations')->insertGetId([
        'branch_id' => $this->sha->id,
        'zone_id' => $zoneId,
        'code' => 'LOC-QC-1',
        'status' => 'active',
        'pick_priority' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $batchId = (int) DB::table('batches')->insertGetId([
        'product_id' => $productId,
        'batch_code' => 'LOAD-QC-1',
        'production_date' => now()->toDateString(),
        'expiry_date' => now()->addMonths(6)->toDateString(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('stock_balances')->insert([
        'branch_id' => $this->sha->id,
        'product_id' => $productId,
        'batch_id' => $batchId,
        'location_id' => $locationId,
        'status' => 'available',
        'quantity_units' => 5 * $upc,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Livewire\Livewire::test(CashierPosPage::class)
        ->call('addToCart', $productId)
        ->call('goToStep', 2)
        ->assertSet('step', 2)
        ->callAction('quickAddCustomer', [
            'name' => 'Selam Mini Market',
            'code' => 'SELAM-MM',
            'phone' => '+251911223344',
            'license_no' => 'LIC-9090',
        ])
        ->assertHasNoActionErrors()
        ->assertSet('customerType', 'registered')
        ->assertSet('step', 3);

    $created = DB::table('customers')
        ->where('branch_id', $this->sha->id)
        ->where('code', 'SELAM-MM')
        ->first();

    expect($created)->not->toBeNull();
    expect($created->name)->toBe('Selam Mini Market');
    expect($created->status)->toBe('active');
});
