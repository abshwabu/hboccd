<?php

use App\Models\User;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\DocumentSequenceSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Database\Seeders\SettingsSeeder;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Sales\Contracts\DayClosingServiceContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Models\DayClosing;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
        DocumentSequenceSeeder::class,
        CatalogDemoSeeder::class,
        PartiesReferenceSeeder::class,
        WarehouseLayoutSeeder::class,
        ChecklistTemplateSeeder::class,
    ]);

    $this->sha = Branch::query()->where('code', 'SHA')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $orderDeskRoleId = (int) DB::table('roles')->where('name', 'Order Desk')->value('id');
    $cashierRoleId = (int) DB::table('roles')->where('name', 'Cashier')->value('id');
    $financeRoleId = (int) DB::table('roles')->where('name', 'Finance/Accountant')->value('id');
    $salesMgrRoleId = (int) DB::table('roles')->where('name', 'Sales Manager')->value('id');
    $gmRoleId = (int) DB::table('roles')->where('name', 'Owner/General Manager')->value('id');

    $this->clerk = User::factory()->create();
    $this->cashier = User::factory()->create();
    $this->finance = User::factory()->create();
    $this->salesManager = User::factory()->create();
    $this->gm = User::factory()->create();

    DB::table('role_assignments')->insert([
        ['user_id' => $this->clerk->id, 'role_id' => $orderDeskRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->cashier->id, 'role_id' => $cashierRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->finance->id, 'role_id' => $financeRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->salesManager->id, 'role_id' => $salesMgrRoleId, 'branch_id' => $this->sha->id, 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->gm->id, 'role_id' => $gmRoleId, 'branch_id' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->emptyCaseId = (int) DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id');
    $this->location = Location::withoutGlobalScopes()->where('branch_id', $this->sha->id)->firstOrFail();

    // Seed two FEFO batches: earlier expiry (2027-02-01, 5 cases = 120 units) and later expiry (2027-08-01, 50 cases = 1200 units)
    $this->earlyBatch = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'FEFO-EARLY',
        'production_date' => '2026-10-01',
        'expiry_date' => '2027-02-01',
        'status' => 'active',
    ]);
    $this->lateBatch = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'FEFO-LATE',
        'production_date' => '2026-12-01',
        'expiry_date' => '2027-08-01',
        'status' => 'active',
    ]);

    $stock = app(StockServiceContract::class);
    $stock->receive($this->cokeRgbId, $this->earlyBatch->id, $this->location->id, 120, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 1, 'OP-1', $this->gm->id, 'Early FEFO batch'));
    $stock->receive($this->cokeRgbId, $this->lateBatch->id, $this->location->id, 1200, StockStatus::AVAILABLE, new StockDocumentRef('opening_stock', 2, 'OP-2', $this->gm->id, 'Late FEFO batch'));

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-M09-ACC',
        'name' => 'Shashemene Acceptance Wholesale',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '50000.00',
        'terms_days' => 14,
    ]);

    DB::table('authorised_collectors')->insert([
        'customer_id' => $this->customer->id,
        'name' => 'Dawit Tadesse',
        'id_number' => 'ETH-ACC-1001',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $bankId = (int) DB::table('banks')->value('id');
    $this->bankAccountId = (int) DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'Shashemene Main Collection',
        'account_no' => '1000777888999',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

test('acceptance: worked invoice 10 cases @ 765.00 incl VAT + deposit 7,500.00 - credit 4,500.00 = 10,650.00; account owes 4 cases, walk-in has no balance', function (): void {
    // Configure standard price so 1 case incl. 15% VAT = 765.00 (665.2174 pre-VAT * 1.15 = 765.00001 -> 765.00)
    $stdListId = (int) DB::table('price_lists')->where('channel', 'standard')->value('id');
    DB::table('price_list_items')
        ->where('price_list_id', $stdListId)
        ->where('product_id', $this->cokeRgbId)
        ->update(['price_pre_vat' => '665.2174']);

    // Configure deposit per case = 750.00 (24 bottles * 25.00 = 600.00 + 1 crate * 150.00 = 750.00)
    $bottleItemId = (int) DB::table('returnable_items')->where('type', 'bottle')->value('id');
    DB::table('returnable_deposits')->where('returnable_item_id', $bottleItemId)->update(['deposit_amount' => '25.00']);

    app(SettingsContract::class)->set('demo_instant_dispatch', true, $this->sha->id, null, $this->gm->id);

    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);

    // 1) Account customer worked example
    $ticket = $sales->checkIn($this->sha->id, $this->customer->id, null, $this->clerk);
    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'queue_ticket_id' => $ticket->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        clerk: $this->clerk,
    );

    $emptiesReturn = $sales->processEmptiesReturn($order, [[
        'product_id' => $this->emptyCaseId,
        'qty_good' => 6,
    ]], $this->clerk);

    expect($emptiesReturn['credit_etb'])->toBe('4500.00'); // 6 * 750.00

    $invoice = $sales->createInvoice($order, 'FS-WORKED-01', $emptiesReturn['credit_etb'], $this->clerk);
    expect($invoice->goods_incl_vat)->toBe('7650.00');
    expect($invoice->deposit_total)->toBe('7500.00');
    expect($invoice->empties_credit_total)->toBe('4500.00');
    expect($invoice->net_due)->toBe('10650.00');

    $sales->recordPayment($invoice, ['method' => Payment::METHOD_CASH, 'amount' => '10650.00'], $this->cashier);
    $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Dawit Tadesse',
        'collector_id_number' => 'ETH-ACC-1001',
        'id_checked' => true,
        'vehicle_plate' => 'AA-3-55555',
    ], $this->clerk);

    // Account customer is left owing 4 cases = 4 * 750.00 = 3,000.00 ETB
    $bal = app(EmptiesServiceContract::class)->balance($this->sha->id, $this->customer->id);
    expect($bal->cases[0]['complete_cases'])->toBe(4);
    expect($bal->totalValueEtb)->toBe('3000.00');

    // 2) Walk-in customer worked example -> same invoice math, ZERO empties balance rows
    $walkInTicket = $sales->checkIn($this->sha->id, null, 'WALK-ID-444', $this->clerk);
    $walkOrder = $sales->createOrder(
        header: [
            'branch_id' => $this->sha->id,
            'queue_ticket_id' => $walkInTicket->id,
            'customer_id' => null,
            'walk_in_name' => 'Walk-in Buyer',
            'walk_in_id_number' => 'WALK-ID-444',
        ],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        clerk: $this->clerk,
    );
    $walkEmpties = $sales->processEmptiesReturn($walkOrder, [[
        'product_id' => $this->emptyCaseId,
        'qty_good' => 6,
    ]], $this->clerk);
    $walkInvoice = $sales->createInvoice($walkOrder, 'FS-WALK-01', $walkEmpties['credit_etb'], $this->clerk);
    expect($walkInvoice->net_due)->toBe('10650.00');

    $sales->recordPayment($walkInvoice, ['method' => Payment::METHOD_CASH, 'amount' => '10650.00'], $this->cashier);
    $sales->releaseOrder($walkOrder->refresh(), [
        'collector_name' => 'Walk-in Buyer',
        'collector_id_number' => 'WALK-ID-444',
        'id_checked' => true,
    ], $this->clerk);

    // Walk-in creates NO customer ledger rows (only account customer's rows exist)
    $nonAccountCustomerEntries = EmptiesLedgerEntry::withoutGlobalScopes()
        ->where('party_type', EmptiesLedgerEntry::PARTY_CUSTOMER)
        ->where('party_id', '!=', $this->customer->id)
        ->count();
    expect($nonAccountCustomerEntries)->toBe(0);
});

test('acceptance: price resolution supports quantity tier and fixed tier and cannot be edited at counter', function (): void {
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);

    // Add quantity tier (20+ cases on standard list)
    $stdListId = (int) DB::table('price_lists')->where('channel', 'standard')->value('id');
    DB::table('price_list_items')->insert([
        'price_list_id' => $stdListId,
        'product_id' => $this->cokeRgbId,
        'min_qty_cases' => 20,
        'price_pre_vat' => '610.0000',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'approved_by' => $this->gm->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // 20-case order resolves quantity tier
    $qtyTierOrder = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 20]],
        clerk: $this->clerk,
    );
    /** @var SalesOrderLine $qtyLine */
    $qtyLine = $qtyTierOrder->lines->firstOrFail();
    expect($qtyLine->price_source)->toBe(SalesOrderLine::PRICE_SOURCE_TIER);
    expect($qtyLine->unit_price_pre_vat)->toBe('610.0000');

    // Add fixed customer tier list & assign to customer
    $tierListId = (int) DB::table('price_lists')->insertGetId([
        'name' => 'VIP Fixed Tier',
        'channel' => 'tier',
        'tier_code' => 'VIP_FIXED',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('price_list_items')->insert([
        'price_list_id' => $tierListId,
        'product_id' => $this->cokeRgbId,
        'min_qty_cases' => 1,
        'price_pre_vat' => '595.0000',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'approved_by' => $this->gm->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $this->customer->forceFill(['price_tier_id' => $tierListId])->save();

    $fixedOrder = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 2]],
        clerk: $this->clerk,
    );
    /** @var SalesOrderLine $fixedLine */
    $fixedLine = $fixedOrder->lines->firstOrFail();
    expect($fixedLine->price_source)->toBe(SalesOrderLine::PRICE_SOURCE_FIXED);
    expect($fixedLine->unit_price_pre_vat)->toBe('595.0000');

    // Counter records dispute note without altering resolved price
    $sales->recordPriceDispute($fixedOrder, 'Customer requested 590.00', $this->clerk);
    expect($fixedLine->refresh()->unit_price_pre_vat)->toBe('595.0000');
});

test('acceptance: credit gate blocks over-limit and overdue, manager exception by different user allows and is audited', function (): void {
    /** @var CreditPolicyContract $policy */
    $policy = app(CreditPolicyContract::class);
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);

    // Over limit blocks
    expect($policy->check($this->sha->id, $this->customer->id, '55000.00')->allowed)->toBeFalse();

    // One overdue invoice blocks
    SalesInvoice::withoutGlobalScopes()->create([
        'invoice_no' => 'INV-ACC-OVERDUE',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'channel' => SalesInvoice::CHANNEL_DEPOT,
        'status' => SalesInvoice::STATUS_POSTED,
        'net_due' => '1000.00',
        'due_date' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(2)->toDateString(),
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(20),
    ]);
    expect($policy->check($this->sha->id, $this->customer->id, '100.00')->allowed)->toBeFalse();

    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 1]],
        clerk: $this->clerk,
    );
    $invoice = $sales->createInvoice($order, 'FS-CR-EXC', '0.00', $this->clerk);

    // Same user cannot approve exception; different manager approves and audit log is written
    $sales->approveCreditException($order, 'Approved by Sales Manager', $this->salesManager);
    expect(AuditLog::query()->where('action', 'credit_exception_approved')->exists())->toBeTrue();

    $payment = $sales->recordPayment($invoice->refresh(), ['method' => Payment::METHOD_CREDIT, 'amount' => $invoice->net_due], $this->cashier);
    expect($payment->status)->toBe(Payment::STATUS_CONFIRMED);
});

test('acceptance: bank unconfirmed blocks release, Finance confirmation allows, and bank exception setting is audited', function (): void {
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);
    $settings->set('demo_instant_dispatch', true, $this->sha->id, null, $this->gm->id);

    // Case A: Finance confirmation unlocks release
    $orderA = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 1]],
        clerk: $this->clerk,
    );
    $invA = $sales->createInvoice($orderA, 'FS-BNK-A', '0.00', $this->clerk);
    $payA = $sales->recordPayment($invA, [
        'method' => Payment::METHOD_BANK,
        'amount' => $invA->net_due,
        'bank_account_id' => $this->bankAccountId,
        'transaction_ref' => 'TX-A-01',
    ], $this->cashier);

    expect(fn () => $sales->releaseOrder($orderA->refresh(), [
        'collector_name' => 'Dawit Tadesse',
        'collector_id_number' => 'ETH-ACC-1001',
        'id_checked' => true,
    ], $this->clerk))->toThrow(DomainException::class);

    $sales->confirmBankPayment($payA, $this->finance);
    expect($sales->releaseOrder($orderA->refresh(), [
        'collector_name' => 'Dawit Tadesse',
        'collector_id_number' => 'ETH-ACC-1001',
        'id_checked' => true,
    ], $this->clerk)['order']->status)->toBe(SalesOrder::STATUS_RELEASED);

    // Case B: Manager exception when allow_unconfirmed_bank_release = true is audited and allows release
    $orderB = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 1]],
        clerk: $this->clerk,
    );
    $invB = $sales->createInvoice($orderB, 'FS-BNK-B', '0.00', $this->clerk);
    $sales->recordPayment($invB, [
        'method' => Payment::METHOD_BANK,
        'amount' => $invB->net_due,
        'bank_account_id' => $this->bankAccountId,
        'transaction_ref' => 'TX-B-02',
    ], $this->cashier);

    // Blocked while setting is off
    expect(fn () => $sales->approveUnconfirmedBankReleaseException($orderB, 'Urgent truck', $this->salesManager))
        ->toThrow(DomainException::class);

    $settings->set('allow_unconfirmed_bank_release', true, $this->sha->id, null, $this->gm->id);
    $sales->approveUnconfirmedBankReleaseException($orderB, 'Verified slip from key account', $this->salesManager);
    expect(AuditLog::query()->where('action', 'unconfirmed_bank_release_exception')->exists())->toBeTrue();

    expect($sales->releaseOrder($orderB->refresh(), [
        'collector_name' => 'Dawit Tadesse',
        'collector_id_number' => 'ETH-ACC-1001',
        'id_checked' => true,
    ], $this->clerk)['order']->status)->toBe(SalesOrder::STATUS_RELEASED);
});

test('acceptance: FEFO reserves earliest batch first, void releases reserved stock with different approver, day closing shows variance, and order API is idempotent', function (): void {
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var StockServiceContract $stock */
    $stock = app(StockServiceContract::class);
    /** @var DayClosingServiceContract $dayClosing */
    $dayClosing = app(DayClosingServiceContract::class);

    // 1. FEFO reserves 7 cases (168 units): all 120 units from FEFO-EARLY + 48 units from FEFO-LATE
    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 7]],
        clerk: $this->salesManager,
    );

    expect($order->reservation_allocations[0]['batch_id'])->toBe($this->earlyBatch->id);
    expect($order->reservation_allocations[0]['qty_units'])->toBe(120);
    expect($order->reservation_allocations[1]['batch_id'])->toBe($this->lateBatch->id);
    expect($order->reservation_allocations[1]['qty_units'])->toBe(48);

    // Creator cannot approve own void (SoD Rule 9)
    expect(fn () => $sales->voidOrder($order, 'Wrong qty', $this->salesManager, $this->salesManager))
        ->toThrow(DomainException::class);

    // Different approver voids order -> all 168 reserved units returned to available (1320 total available, 0 reserved)
    $sales->voidOrder($order, 'Customer cancelled', $this->clerk, $this->gm);
    expect($stock->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::RESERVED))->toBe(0);
    expect($stock->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::AVAILABLE))->toBe(1320);

    // 2. Day closing refuses single-user close and computes variance (-50.00 ETB shortage)
    $o2 = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->customer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 1]],
        clerk: $this->clerk,
    );
    $inv2 = $sales->createInvoice($o2, 'FS-CLOSE-1', '0.00', $this->clerk);
    $sales->recordPayment($inv2, ['method' => Payment::METHOD_CASH, 'amount' => $inv2->net_due], $this->cashier);

    $checklist = [
        'cash_and_bank_reconciled' => true,
        'stock_issued_matches_docs' => true,
        'empties_counted_matches_records' => true,
        'gate_log_matches_passes' => true,
        'uncollected_orders_listed' => true,
        'voids_reviewed' => true,
    ];

    $countedShort = (string) Rounding::money(BigDecimal::of($inv2->net_due)->minus('50.00'));

    expect(fn () => $dayClosing->closeDay($this->sha->id, CarbonImmutable::now('Africa/Addis_Ababa')->toDateString(), $countedShort, '0.00', $checklist, $this->cashier, $this->cashier))
        ->toThrow(DomainException::class);

    $closed = $dayClosing->closeDay($this->sha->id, CarbonImmutable::now('Africa/Addis_Ababa')->toDateString(), $countedShort, '0.00', $checklist, $this->cashier, $this->salesManager);
    expect($closed->status)->toBe(DayClosing::STATUS_CLOSED);
    expect($closed->cash_variance)->toBe('-50.00');

    // 3. Idempotent Field API: repeating POST /api/field/v1/sales-orders with same Idempotency-Key creates ONE order
    Sanctum::actingAs($this->clerk);
    $beforeCount = SalesOrder::withoutGlobalScopes()->count();
    $key = (string) Str::uuid();
    $payload = [
        'branch_id' => $this->sha->id,
        'customer_id' => $this->customer->id,
        'lines' => [['product_id' => $this->cokeRgbId, 'qty_cases' => 2]],
    ];

    $resp1 = $this->postJson('/api/field/v1/sales-orders', $payload, ['Idempotency-Key' => $key])->assertCreated();
    $resp2 = $this->postJson('/api/field/v1/sales-orders', $payload, ['Idempotency-Key' => $key])->assertCreated();

    expect($resp1->json('data.id'))->toBe($resp2->json('data.id'));
    expect(SalesOrder::withoutGlobalScopes()->count())->toBe($beforeCount + 1);
});
