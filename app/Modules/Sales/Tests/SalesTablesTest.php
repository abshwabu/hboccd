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
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\DayClosing;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentAllocation;
use App\Modules\Sales\Models\QueueTicket;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Exceptions\ImmutableDocumentException;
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
    $this->kof = Branch::query()->where('code', 'KOF')->firstOrFail();
    app(BranchContextContract::class)->setBranch($this->sha->id);

    $this->user = User::factory()->create();
    $this->cokeRgbId = (int) DB::table('products')->where('code', 'COKE-300-CR-24RB')->value('id');
    $this->crateItemId = (int) DB::table('returnable_items')->where('type', 'crate')->value('id');

    $this->customer = Customer::withoutGlobalScopes()->create([
        'branch_id' => $this->sha->id,
        'code' => 'CUST-SLS-01',
        'name' => 'Shashemene Depot Customer',
        'type' => Customer::TYPE_ACCOUNT,
        'credit_limit' => '100000.00',
    ]);
});

test('all depot sales tables persist cleanly with decimal precision, branch scoping, and immutability', function (): void {
    $now = CarbonImmutable::now('Africa/Addis_Ababa');

    $ticket = QueueTicket::query()->create([
        'branch_id' => $this->sha->id,
        'number' => 'Q-001',
        'customer_id' => $this->customer->id,
        'issued_at' => $now,
        'status' => QueueTicket::STATUS_WAITING,
    ]);

    $order = SalesOrder::query()->create([
        'order_no' => 'SO-SHA-2026-000001',
        'branch_id' => $this->sha->id,
        'queue_ticket_id' => $ticket->id,
        'customer_id' => $this->customer->id,
        'status' => SalesOrder::STATUS_ENTERED,
        'goods_pre_vat' => '5000.00',
        'vat_total' => '750.00',
        'goods_incl_vat' => '5750.00',
        'created_by' => $this->user->id,
    ]);

    $orderLine = SalesOrderLine::query()->create([
        'sales_order_id' => $order->id,
        'product_id' => $this->cokeRgbId,
        'qty_cases' => 10,
        'qty_loose' => 0,
        'unit_price_pre_vat' => '500.1234',
        'price_source' => SalesOrderLine::PRICE_SOURCE_TIER,
        'vat' => '750.19',
        'line_total' => '5751.42',
    ]);

    expect($orderLine->unit_price_pre_vat)->toBe('500.1234');

    $invoice = SalesInvoice::query()->create([
        'invoice_no' => 'INV-SHA-2026-000001',
        'branch_id' => $this->sha->id,
        'order_id' => $order->id,
        'customer_id' => $this->customer->id,
        'channel' => SalesInvoice::CHANNEL_DEPOT,
        'fs_number' => 'FS-000123',
        'status' => SalesInvoice::STATUS_DRAFT,
        'goods_pre_vat' => '5000.00',
        'vat_total' => '750.00',
        'goods_incl_vat' => '5750.00',
        'deposit_total' => '3900.00',
        'empties_credit_total' => '2340.00',
        'net_due' => '7310.00',
        'created_by' => $this->user->id,
    ]);

    SalesInvoiceLine::query()->create([
        'sales_invoice_id' => $invoice->id,
        'line_type' => SalesInvoiceLine::TYPE_GOODS,
        'product_id' => $this->cokeRgbId,
        'qty' => 10,
        'unit' => 'case',
        'unit_price' => '500.0000',
        'amount' => '5750.00',
    ]);
    SalesInvoiceLine::query()->create([
        'sales_invoice_id' => $invoice->id,
        'line_type' => SalesInvoiceLine::TYPE_DEPOSIT,
        'product_id' => $this->cokeRgbId,
        'qty' => 10,
        'unit' => 'case',
        'unit_price' => '390.0000',
        'amount' => '3900.00',
    ]);
    SalesInvoiceLine::query()->create([
        'sales_invoice_id' => $invoice->id,
        'line_type' => SalesInvoiceLine::TYPE_EMPTIES_CREDIT,
        'returnable_item_id' => $this->crateItemId,
        'qty' => 6,
        'unit' => 'case',
        'unit_price' => '390.0000',
        'amount' => '-2340.00',
    ]);

    expect($invoice->lines()->count())->toBe(3);

    // Posted invoice is immutable
    $invoice->post($this->user);
    expect(fn () => $invoice->update(['net_due' => '1.00']))->toThrow(ImmutableDocumentException::class);

    // Payment & allocation
    $payment = Payment::query()->create([
        'branch_id' => $this->sha->id,
        'payment_no' => 'RCP-SHA-2026-000001',
        'invoice_id' => $invoice->id,
        'customer_id' => $this->customer->id,
        'method' => Payment::METHOD_CASH,
        'amount' => '7310.00',
        'status' => Payment::STATUS_CONFIRMED,
        'received_by' => $this->user->id,
        'confirmed_by' => $this->user->id,
        'confirmed_at' => $now,
    ]);

    PaymentAllocation::query()->create([
        'branch_id' => $this->sha->id,
        'payment_id' => $payment->id,
        'invoice_id' => $invoice->id,
        'amount' => '7310.00',
        'allocated_at' => $now,
    ]);

    expect($payment->allocations()->count())->toBe(1);

    // Gate pass header
    $pass = GatePass::query()->create([
        'branch_id' => $this->sha->id,
        'pass_no' => 'GP-SHA-2026-000001',
        'sales_order_id' => $order->id,
        'sales_invoice_id' => $invoice->id,
        'customer_id' => $this->customer->id,
        'status' => GatePass::STATUS_ISSUED,
        'issued_by' => $this->user->id,
        'issued_at' => $now,
    ]);
    expect($pass->status)->toBe(GatePass::STATUS_ISSUED);

    // Day closing
    $closing = DayClosing::query()->create([
        'branch_id' => $this->sha->id,
        'business_date' => '2026-12-14',
        'expected_cash' => '7310.00',
        'counted_cash' => '7310.00',
        'cash_variance' => '0.00',
        'expected_bank' => '0.00',
        'confirmed_bank' => '0.00',
        'bank_variance' => '0.00',
        'status' => DayClosing::STATUS_OPEN,
        'cashier_id' => $this->user->id,
    ]);
    expect($closing->expected_cash)->toBe('7310.00');

    // Branch isolation: switching to Kofele hides all Shashemene records
    app(BranchContextContract::class)->setBranch($this->kof->id);
    expect(QueueTicket::query()->count())->toBe(0);
    expect(SalesOrder::query()->count())->toBe(0);
    expect(SalesInvoice::query()->count())->toBe(0);
    expect(Payment::query()->count())->toBe(0);
    expect(GatePass::query()->count())->toBe(0);
    expect(DayClosing::query()->count())->toBe(0);
});

test('payment model strictly rejects mobile money and invalid methods', function (): void {
    expect(fn () => Payment::query()->create([
        'branch_id' => $this->sha->id,
        'payment_no' => 'RCP-SHA-MOB-1',
        'method' => 'mobile_money',
        'amount' => '100.00',
        'status' => Payment::STATUS_UNCONFIRMED,
    ]))->toThrow(InvalidArgumentException::class);
});
