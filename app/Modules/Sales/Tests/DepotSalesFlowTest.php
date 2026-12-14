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
use App\Modules\Core\Models\Branch;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Parties\Database\Seeders\PartiesReferenceSeeder;
use App\Modules\Parties\Models\Customer;
use App\Modules\Receiving\Database\Seeders\ChecklistTemplateSeeder;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Sales\Contracts\DayClosingServiceContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Events\DayClosed;
use App\Modules\Sales\Events\PaymentConfirmed;
use App\Modules\Sales\Events\PaymentReceived;
use App\Modules\Sales\Events\SaleReleased;
use App\Modules\Sales\Events\SalesInvoicePosted;
use App\Modules\Sales\Jobs\NotifyUncollectedOrdersJob;
use App\Modules\Sales\Models\DayClosing;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\Database\Seeders\WarehouseLayoutSeeder;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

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

    // Seed 50 cases (1,200 units) of available FEFO stock for COKE-300-CR-24RB
    $location = Location::withoutGlobalScopes()->where('branch_id', $this->sha->id)->firstOrFail();
    $batch = Batch::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'product_id' => $this->cokeRgbId,
        'batch_code' => 'BATCH-COKE-FEFO-1',
        'production_date' => '2026-11-01',
        'expiry_date' => '2027-06-01',
        'status' => 'active',
    ]);

    app(StockServiceContract::class)->receive(
        productId: $this->cokeRgbId,
        batchId: $batch->id,
        locationId: $location->id,
        qty: 1200,
        status: StockStatus::AVAILABLE,
        document: new StockDocumentRef('opening_stock', 1, 'OPEN-1', $this->gm->id, 'Opening stock'),
    );

    $this->accountCustomer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-DEPOT-01',
        'name' => 'Shashemene Active Account',
        'type' => Customer::TYPE_ACCOUNT,
        'status' => Customer::STATUS_ACTIVE,
        'credit_limit' => '50000.00',
        'terms_days' => 14,
    ]);

    DB::table('authorised_collectors')->insert([
        'customer_id' => $this->accountCustomer->id,
        'name' => 'Abebe Kebede',
        'id_number' => 'ETH-ID-9988',
        'phone' => '0911000111',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $bankId = (int) DB::table('banks')->value('id');
    $this->bankAccountId = (int) (DB::table('bank_accounts')->value('id') ?: DB::table('bank_accounts')->insertGetId([
        'branch_id' => $this->sha->id,
        'bank_id' => $bankId,
        'account_name' => 'Haji Buno Shashemene',
        'account_no' => '1000123456789',
        'type' => 'collection',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]));
});

test('full depot counter sales flow works end-to-end with events, collector guard, empties credit, and FEFO stock issue', function (): void {
    Event::fake([SalesInvoicePosted::class, PaymentReceived::class, SaleReleased::class]);

    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);

    // 1. Walk-in check-in without ID is rejected
    expect(fn () => $sales->checkIn($this->sha->id, null, null, $this->clerk))
        ->toThrow(InvalidArgumentException::class);

    $ticket = $sales->checkIn($this->sha->id, $this->accountCustomer->id, null, $this->clerk);
    expect($ticket->number)->toBe('Q-001');

    // 2. Customer check
    $walkInCheck = $sales->customerCheck($this->sha->id, null);
    expect($walkInCheck['credit_allowed'])->toBeFalse();

    $acctCheck = $sales->customerCheck($this->sha->id, $this->accountCustomer->id);
    expect($acctCheck['credit_allowed'])->toBeTrue();
    expect($acctCheck['credit_limit'])->toBe('50000.00');

    // 3. Create order (10 cases) -> FEFO reserves 240 units
    $order = $sales->createOrder(
        header: [
            'branch_id' => $this->sha->id,
            'queue_ticket_id' => $ticket->id,
            'customer_id' => $this->accountCustomer->id,
        ],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 10]],
        clerk: $this->clerk,
    );

    expect($order->status)->toBe(SalesOrder::STATUS_RESERVED);
    expect(app(StockServiceContract::class)->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::RESERVED))->toBe(240);

    // Price dispute note recorded for Sales Manager
    $order = $sales->recordPriceDispute($order, 'Customer claims tier discount should apply', $this->clerk);
    expect($order->price_dispute_note)->toContain('tier discount');

    // 4. Empties return: 6 good, 1 foreign, 1 broken -> rejects 2, credits 6 * 390 = 2340.00
    $emptiesReturn = $sales->processEmptiesReturn($order, [[
        'product_id' => $this->emptyCaseId,
        'qty_good' => 6,
        'qty_foreign' => 1,
        'qty_broken' => 1,
    ]], $this->clerk);

    expect($emptiesReturn['rejected_qty'])->toBe(2);
    expect($emptiesReturn['credit_etb'])->toBe('2340.00');

    // 5. Three-line invoice with FS number
    $invoice = $sales->createInvoice($order, 'FS-009876', $emptiesReturn['credit_etb'], $this->clerk);
    expect($invoice->fs_number)->toBe('FS-009876');
    expect($invoice->deposit_total)->toBe('3900.00');
    expect($invoice->empties_credit_total)->toBe('2340.00');
    expect($invoice->lines()->count())->toBe(3);

    // 6. Release blocked BEFORE payment
    expect(fn () => $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Abebe Kebede',
        'collector_id_number' => 'ETH-ID-9988',
        'id_checked' => true,
    ], $this->clerk))->toThrow(DomainException::class);

    // Record cash payment
    $payment = $sales->recordPayment($invoice, [
        'method' => Payment::METHOD_CASH,
        'amount' => $invoice->net_due,
    ], $this->cashier);
    expect($payment->status)->toBe(Payment::STATUS_CONFIRMED);
    Event::assertDispatched(PaymentReceived::class);

    // 8. Release blocked while demo_instant_dispatch is OFF (default)
    expect(fn () => $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Abebe Kebede',
        'collector_id_number' => 'ETH-ID-9988',
        'id_checked' => true,
    ], $this->clerk))->toThrow(DomainException::class);

    // Turn on demo_instant_dispatch
    $settings->set('demo_instant_dispatch', true, $this->sha->id, null, $this->gm->id);

    // Collector guard blocks unauthorised collector or unticked ID check
    expect(fn () => $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Unknown Person',
        'collector_id_number' => 'BAD-ID',
        'id_checked' => true,
    ], $this->clerk))->toThrow(DomainException::class);

    expect(fn () => $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Abebe Kebede',
        'collector_id_number' => 'ETH-ID-9988',
        'id_checked' => false,
    ], $this->clerk))->toThrow(DomainException::class);

    // Successful release
    $released = $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Abebe Kebede',
        'collector_id_number' => 'ETH-ID-9988',
        'id_checked' => true,
        'vehicle_plate' => 'AA-3-12345',
    ], $this->clerk);

    expect($released['order']->status)->toBe(SalesOrder::STATUS_RELEASED);
    expect($released['invoice']->status)->toBe(SalesInvoice::STATUS_POSTED);
    expect($released['gate_pass']->pass_no)->toStartWith('GP-SHA-');

    // Reserved stock issued (0 reserved, 960 available)
    expect(app(StockServiceContract::class)->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::RESERVED))->toBe(0);
    expect(app(StockServiceContract::class)->balanceUnits($this->sha->id, $this->cokeRgbId, StockStatus::AVAILABLE))->toBe(960);

    // Customer empties balance: +10 issued - 6 returned = +4 cases (1560.00 ETB)
    $empBal = app(EmptiesServiceContract::class)->balance($this->sha->id, $this->accountCustomer->id);
    expect($empBal->cases[0]['complete_cases'])->toBe(4);
    expect($empBal->totalValueEtb)->toBe('1560.00');

    Event::assertDispatched(SalesInvoicePosted::class);
    Event::assertDispatched(SaleReleased::class);
});

test('bank payment stays unconfirmed until Finance confirms, and unconfirmed bank release requires setting + manager exception', function (): void {
    Event::fake([PaymentConfirmed::class]);

    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var SettingsContract $settings */
    $settings = app(SettingsContract::class);
    $settings->set('demo_instant_dispatch', true, $this->sha->id, null, $this->gm->id);

    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->accountCustomer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 2]],
        clerk: $this->clerk,
    );
    $invoice = $sales->createInvoice($order, 'FS-BANK-1', '0.00', $this->clerk);

    // Bank payment without ref fails
    expect(fn () => $sales->recordPayment($invoice, [
        'method' => Payment::METHOD_BANK,
        'amount' => $invoice->net_due,
    ], $this->cashier))->toThrow(InvalidArgumentException::class);

    // Valid bank payment starts unconfirmed
    $payment = $sales->recordPayment($invoice, [
        'method' => Payment::METHOD_BANK,
        'amount' => $invoice->net_due,
        'bank_account_id' => $this->bankAccountId,
        'transaction_ref' => 'CBE-TX-998877',
    ], $this->cashier);
    expect($payment->status)->toBe(Payment::STATUS_UNCONFIRMED);

    // Release blocked while unconfirmed
    expect(fn () => $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Abebe Kebede',
        'collector_id_number' => 'ETH-ID-9988',
        'id_checked' => true,
    ], $this->clerk))->toThrow(DomainException::class);

    // Finance confirms against statement -> release now succeeds
    $confirmed = $sales->confirmBankPayment($payment, $this->finance);
    expect($confirmed->status)->toBe(Payment::STATUS_CONFIRMED);
    Event::assertDispatched(PaymentConfirmed::class);

    $released = $sales->releaseOrder($order->refresh(), [
        'collector_name' => 'Abebe Kebede',
        'collector_id_number' => 'ETH-ID-9988',
        'id_checked' => true,
    ], $this->clerk);
    expect($released['order']->status)->toBe(SalesOrder::STATUS_RELEASED);
});

test('credit gate blocks over-limit and overdue invoices, while manager exception by a different user unlocks credit', function (): void {
    /** @var CreditPolicyContract $creditPolicy */
    $creditPolicy = app(CreditPolicyContract::class);
    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);

    // Over credit limit (50,000 limit, request 60,000) -> blocked
    $overLimit = $creditPolicy->check($this->sha->id, $this->accountCustomer->id, '60000.00');
    expect($overLimit->allowed)->toBeFalse();

    // Seed an overdue posted invoice (due 5 days ago) -> blocks even 100 ETB credit
    SalesInvoice::withoutGlobalScopes()->create([
        'invoice_no' => 'INV-OVERDUE-1',
        'branch_id' => $this->sha->id,
        'customer_id' => $this->accountCustomer->id,
        'channel' => SalesInvoice::CHANNEL_DEPOT,
        'status' => SalesInvoice::STATUS_POSTED,
        'net_due' => '5000.00',
        'due_date' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(5)->toDateString(),
        'posted_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subDays(20),
        'posted_by' => $this->clerk->id,
    ]);

    $overdueCheck = $creditPolicy->check($this->sha->id, $this->accountCustomer->id, '100.00');
    expect($overdueCheck->allowed)->toBeFalse();
    expect($overdueCheck->overdueCount)->toBe(1);

    // Order credit payment blocked without exception, allowed after different manager approves exception
    $order = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->accountCustomer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 1]],
        clerk: $this->clerk,
    );
    $invoice = $sales->createInvoice($order, 'FS-CR-1', '0.00', $this->clerk);

    expect(fn () => $sales->recordPayment($invoice, [
        'method' => Payment::METHOD_CREDIT,
        'amount' => $invoice->net_due,
    ], $this->cashier))->toThrow(DomainException::class);

    $sales->approveCreditException($order, 'GM approved one-off exception pending bank clearance', $this->salesManager);

    $payment = $sales->recordPayment($invoice->refresh(), [
        'method' => Payment::METHOD_CREDIT,
        'amount' => $invoice->net_due,
    ], $this->cashier);
    expect($payment->method)->toBe(Payment::METHOD_CREDIT);
});

test('uncollected paid orders alert, void requires supervisor SoD, and day closing enforces checklist + SoD Rule 7', function (): void {
    Event::fake([DayClosed::class]);

    /** @var DepotSalesServiceContract $sales */
    $sales = app(DepotSalesServiceContract::class);
    /** @var DayClosingServiceContract $dayClosing */
    $dayClosing = app(DayClosingServiceContract::class);

    // Order 1: paid cash and left uncollected > 24h
    $order1 = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->accountCustomer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 2]],
        clerk: $this->clerk,
    );
    $inv1 = $sales->createInvoice($order1, 'FS-UNC-1', '0.00', $this->clerk);
    $sales->recordPayment($inv1, ['method' => Payment::METHOD_CASH, 'amount' => $inv1->net_due], $this->cashier);

    // Backdate paid_at by 30 hours
    $order1->forceFill(['paid_at' => CarbonImmutable::now('Africa/Addis_Ababa')->subHours(30)])->save();
    expect($sales->uncollectedPaidOrders($this->sha->id, onlyOverdue: true))->toHaveCount(1);

    (new NotifyUncollectedOrdersJob)->handle($sales, app(NotificationServiceContract::class));

    // Order 2: voided -> creator cannot approve (SoD Rule 9), supervisor approves and releases reserved stock
    $order2 = $sales->createOrder(
        header: ['branch_id' => $this->sha->id, 'customer_id' => $this->accountCustomer->id],
        lines: [['product_id' => $this->cokeRgbId, 'qty_cases' => 3]],
        clerk: $this->salesManager,
    );

    expect(fn () => $sales->voidOrder($order2, 'Duplicate', $this->salesManager, $this->salesManager))
        ->toThrow(DomainException::class);

    $voided = $sales->voidOrder($order2, 'Customer cancelled', $this->clerk, $this->gm);
    expect($voided->status)->toBe(SalesOrder::STATUS_VOID);

    // Day closing: cashier cannot close alone (SoD Rule 7)
    $allChecked = [
        'cash_and_bank_reconciled' => true,
        'stock_issued_matches_docs' => true,
        'empties_counted_matches_records' => true,
        'gate_log_matches_passes' => true,
        'uncollected_orders_listed' => true,
        'voids_reviewed' => true,
    ];

    expect(fn () => $dayClosing->closeDay(
        branchId: $this->sha->id,
        businessDate: CarbonImmutable::now('Africa/Addis_Ababa')->toDateString(),
        countedCash: $inv1->net_due,
        confirmedBank: '0.00',
        checklistAnswers: $allChecked,
        cashier: $this->cashier,
        supervisor: $this->cashier,
    ))->toThrow(DomainException::class);

    // Supervisor co-signs -> day closes cleanly with expected vs counted cash and DayClosed event
    $closed = $dayClosing->closeDay(
        branchId: $this->sha->id,
        businessDate: CarbonImmutable::now('Africa/Addis_Ababa')->toDateString(),
        countedCash: $inv1->net_due,
        confirmedBank: '0.00',
        checklistAnswers: $allChecked,
        cashier: $this->cashier,
        supervisor: $this->salesManager,
    );

    expect($closed->status)->toBe(DayClosing::STATUS_CLOSED);
    expect($closed->expected_cash)->toBe($inv1->net_due);
    expect($closed->cash_variance)->toBe('0.00');
    expect($closed->checklist_run_id)->not->toBeNull();
    Event::assertDispatched(DayClosed::class);
});
