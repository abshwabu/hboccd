<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Sales\Contracts\CollectorGuard;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Contracts\PickListFactory;
use App\Modules\Sales\Contracts\PromotionApplier;
use App\Modules\Sales\DTOs\SalesOrderPickRequestDTO;
use App\Modules\Sales\Events\PaymentConfirmed;
use App\Modules\Sales\Events\PaymentReceived;
use App\Modules\Sales\Events\SaleReleased;
use App\Modules\Sales\Events\SalesInvoicePosted;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentAllocation;
use App\Modules\Sales\Models\QueueTicket;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Support\Qty;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DepotSalesService implements DepotSalesServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly SeparationOfDutiesContract $sod,
        private readonly AuditLoggerContract $audit,
        private readonly NotificationServiceContract $notifications,
        private readonly PriceResolverContract $prices,
        private readonly DepositResolverContract $deposits,
        private readonly StockServiceContract $stock,
        private readonly EmptiesServiceContract $empties,
        private readonly SignoffServiceContract $signoffs,
        private readonly CreditPolicyContract $creditPolicy,
        private readonly PromotionApplier $promotions,
        private readonly PickListFactory $pickLists,
        private readonly CollectorGuard $collectorGuard,
    ) {}

    public function checkIn(
        int $branchId,
        ?int $customerId,
        ?string $walkInIdNumber,
        User $clerk,
    ): QueueTicket {
        if (! $this->access->can($clerk, 'sales.orders.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to check in counter customers.');
        }

        if ($customerId === null && ($walkInIdNumber === null || trim($walkInIdNumber) === '')) {
            throw new InvalidArgumentException('Walk-in customers must provide an ID number at check-in.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $todayCount = QueueTicket::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->whereDate('issued_at', $now->toDateString())
            ->count() + 1;

        /** @var QueueTicket $ticket */
        $ticket = QueueTicket::withoutGlobalScopes()->create([
            'branch_id' => $branchId,
            'number' => sprintf('Q-%03d', $todayCount),
            'customer_id' => $customerId,
            'walk_in_id_number' => $walkInIdNumber !== null ? trim($walkInIdNumber) : null,
            'issued_at' => $now,
            'status' => QueueTicket::STATUS_WAITING,
            'served_by' => $clerk->id,
        ]);

        return $ticket;
    }

    public function customerCheck(int $branchId, ?int $customerId): array
    {
        if ($customerId === null) {
            return [
                'is_walk_in' => true,
                'status' => 'walk_in',
                'credit_allowed' => false,
                'credit_reason' => 'Walk-in customers are not eligible for credit.',
                'credit_limit' => '0.00',
                'open_exposure' => '0.00',
                'empties_balance' => null,
                'active_promotions' => $this->promotions->activePromotionsFor($branchId, null),
            ];
        }

        $customer = DB::table('customers')
            ->where('id', $customerId)
            ->where('branch_id', $branchId)
            ->first(['id', 'code', 'name', 'status', 'credit_limit', 'terms_days', 'credit_blocked_at']);

        if ($customer === null) {
            throw new DomainException("Customer #{$customerId} not found in branch #{$branchId}.");
        }

        $credit = $this->creditPolicy->check($branchId, $customerId, '0.00');
        $emptiesBalance = $this->empties->balance($branchId, $customerId);

        return [
            'is_walk_in' => false,
            'customer_id' => (int) $customer->id,
            'code' => (string) $customer->code,
            'name' => (string) $customer->name,
            'status' => (string) $customer->status,
            'credit_allowed' => $credit->allowed,
            'credit_reason' => $credit->reason,
            'credit_limit' => $credit->creditLimit,
            'open_exposure' => $credit->openExposure,
            'overdue_count' => $credit->overdueCount,
            'empties_balance' => [
                'cases' => $emptiesBalance->cases,
                'total_value_etb' => $emptiesBalance->totalValueEtb,
            ],
            'active_promotions' => $this->promotions->activePromotionsFor($branchId, $customerId),
        ];
    }

    public function createOrder(array $header, array $lines, User $clerk): SalesOrder
    {
        $branchId = $header['branch_id'];
        if (! $this->access->can($clerk, 'sales.orders.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to create sales orders.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('A sales order must have at least one product line.');
        }

        $customerId = $header['customer_id'] ?? null;
        $walkInId = isset($header['walk_in_id_number']) ? trim((string) $header['walk_in_id_number']) : null;
        if ($customerId === null && ($walkInId === null || $walkInId === '')) {
            throw new InvalidArgumentException('Walk-in sales orders require an ID number.');
        }

        $customerObj = $customerId !== null
            ? DB::table('customers')->where('id', $customerId)->where('branch_id', $branchId)->first()
            : null;

        if ($customerId !== null && $customerObj === null) {
            throw new DomainException("Customer #{$customerId} not found in branch #{$branchId}.");
        }

        if ($customerObj !== null && ($customerObj->price_tier_id ?? null) !== null) {
            $tierCode = DB::table('price_lists')->where('id', $customerObj->price_tier_id)->value('tier_code');
            if ($tierCode !== null) {
                $customerObj->tier_code = (string) $tierCode;
            }
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($header, $lines, $clerk, $branchId, $customerId, $customerObj, $walkInId, $now): SalesOrder {
            $orderNo = $this->numbers->next('sales_order', $branchId);

            /** @var SalesOrder $order */
            $order = SalesOrder::withoutGlobalScopes()->create([
                'order_no' => $orderNo,
                'branch_id' => $branchId,
                'queue_ticket_id' => $header['queue_ticket_id'] ?? null,
                'customer_id' => $customerId,
                'walk_in_name' => $header['walk_in_name'] ?? null,
                'walk_in_id_number' => $walkInId,
                'status' => SalesOrder::STATUS_ENTERED,
                'channel' => $header['channel'] ?? SalesInvoice::CHANNEL_DEPOT,
                'created_by' => $clerk->id,
                'notes' => $header['notes'] ?? null,
            ]);

            $goodsPreVat = BigDecimal::of('0.00');
            $vatTotal = BigDecimal::of('0.00');
            $goodsInclVat = BigDecimal::of('0.00');
            $allocations = [];

            $docRef = StockDocumentRef::fromModel($order, $orderNo, $clerk, 'Sales order FEFO reservation', $now);

            foreach ($lines as $line) {
                $productId = (int) $line['product_id'];
                $productRow = DB::table('products')
                    ->where('id', $productId)
                    ->first(['id', 'code', 'units_per_case']);
                if ($productRow === null) {
                    throw new DomainException("Product #{$productId} not found.");
                }

                $qtyCases = max(0, (int) $line['qty_cases']);
                $qtyLoose = max(0, (int) ($line['qty_loose'] ?? 0));
                $unitsPerCase = max(1, (int) $productRow->units_per_case);

                $totalUnits = Qty::fromCases($qtyCases, $unitsPerCase, $qtyLoose)->totalUnits();
                if ($totalUnits <= 0) {
                    throw new InvalidArgumentException("Product {$productRow->code} quantity must be positive.");
                }

                // Resolve price strictly from PriceResolver (never editable at counter)
                $effectiveCasesForTier = max(1, $qtyCases);
                $resolved = $this->prices->resolveById($productId, $customerObj, $effectiveCasesForTier, 'standard', $now);

                $priceSource = str_starts_with($resolved->tierUsed, 'customer_tier:')
                    ? SalesOrderLine::PRICE_SOURCE_FIXED
                    : (str_starts_with($resolved->tierUsed, 'qty_tier:')
                        ? SalesOrderLine::PRICE_SOURCE_TIER
                        : SalesOrderLine::PRICE_SOURCE_STANDARD);

                $casesDecimal = BigDecimal::of((string) $totalUnits)->dividedBy($unitsPerCase, 6, RoundingMode::HalfUp);
                $linePreVat = Rounding::money($resolved->pricePreVat->multipliedBy($casesDecimal));
                $lineVat = Rounding::money($linePreVat->multipliedBy($resolved->vatRatePct)->dividedBy(100, 6, RoundingMode::HalfUp));
                $lineTotal = Rounding::money($linePreVat->plus($lineVat));

                $goodsPreVat = $goodsPreVat->plus($linePreVat);
                $vatTotal = $vatTotal->plus($lineVat);
                $goodsInclVat = $goodsInclVat->plus($lineTotal);

                SalesOrderLine::query()->create([
                    'sales_order_id' => $order->id,
                    'product_id' => $productId,
                    'qty_cases' => $qtyCases,
                    'qty_loose' => $qtyLoose,
                    'unit_price_pre_vat' => (string) Rounding::unitPrice($resolved->pricePreVat),
                    'price_source' => $priceSource,
                    'vat' => (string) $lineVat,
                    'line_total' => (string) $lineTotal,
                    'promotion_id' => null,
                ]);

                // Reserve stock FEFO via StockService::reserve
                $reservation = $this->stock->reserve($productId, $totalUnits, $branchId, $docRef, $now);
                foreach ($reservation->lines as $allocLine) {
                    $allocations[] = [
                        'product_id' => $productId,
                        'batch_id' => $allocLine->batchId,
                        'location_id' => $allocLine->locationId,
                        'qty_units' => $allocLine->qtyUnits,
                    ];
                }
            }

            $largeOrderLimit = $this->settings->get('large_order_value', $branchId);
            $requiresApproval = is_numeric($largeOrderLimit)
                && BigDecimal::of((string) $largeOrderLimit)->isPositive()
                && $goodsInclVat->isGreaterThan(BigDecimal::of((string) $largeOrderLimit));

            $order->forceFill([
                'status' => SalesOrder::STATUS_RESERVED,
                'goods_pre_vat' => (string) Rounding::money($goodsPreVat),
                'vat_total' => (string) Rounding::money($vatTotal),
                'goods_incl_vat' => (string) Rounding::money($goodsInclVat),
                'requires_large_order_approval' => $requiresApproval,
                'reservation_allocations' => $allocations,
            ])->save();

            // Apply promotions via PromotionApplier contract (default no-op; Module 12 overrides)
            $this->promotions->apply($order);

            if ($order->queue_ticket_id !== null) {
                QueueTicket::withoutGlobalScopes()
                    ->where('id', $order->queue_ticket_id)
                    ->update(['status' => QueueTicket::STATUS_SERVING, 'served_by' => $clerk->id, 'served_at' => $now]);
            }

            return $order->refresh()->load('lines');
        });
    }

    public function recordPriceDispute(SalesOrder $order, string $disputeNote, User $clerk): SalesOrder
    {
        $note = trim($disputeNote);
        if ($note === '') {
            throw new InvalidArgumentException('Price dispute note cannot be empty.');
        }

        $order->forceFill(['price_dispute_note' => $note])->save();

        // Notify Sales Manager for review (prices are never edited at counter)
        $salesManagerRoleId = DB::table('roles')->where('name', 'Sales Manager')->value('id');
        if ($salesManagerRoleId !== null) {
            $managerIds = DB::table('role_assignments')
                ->where('role_id', $salesManagerRoleId)
                ->where(static function ($q) use ($order): void {
                    $q->where('branch_id', $order->branch_id)->orWhereNull('branch_id');
                })
                ->pluck('user_id')
                ->all();

            $managers = User::query()->whereIn('id', $managerIds)->get();
            if ($managers->isNotEmpty()) {
                $this->notifications->notify(
                    recipients: $managers,
                    title: "Price dispute on {$order->order_no}",
                    body: "Counter clerk {$clerk->name} recorded a price dispute: {$note}",
                    meta: ['sales_order_id' => $order->id, 'order_no' => $order->order_no],
                );
            }
        }

        return $order->refresh();
    }

    public function processEmptiesReturn(SalesOrder $order, array $countedLines, User $clerk): array
    {
        $goodLinesForCredit = [];
        $rejectedQty = 0;
        $slipLines = [];

        foreach ($countedLines as $line) {
            $good = max(0, (int) $line['qty_good']);
            $damaged = max(0, (int) ($line['qty_damaged'] ?? 0));
            $foreign = max(0, (int) ($line['qty_foreign'] ?? 0));
            $broken = max(0, (int) ($line['qty_broken'] ?? 0));
            $rejectedQty += ($foreign + $broken);

            if ($good > 0) {
                $goodLinesForCredit[] = [
                    'product_id' => $line['product_id'] ?? null,
                    'returnable_item_id' => $line['returnable_item_id'] ?? null,
                    'qty_good' => $good,
                ];
            }

            $slipLines[] = [
                'product_id' => $line['product_id'] ?? null,
                'returnable_item_id' => $line['returnable_item_id'] ?? null,
                'qty_good' => $good,
                'qty_damaged' => $damaged,
                'qty_foreign_rejected' => $foreign,
                'qty_broken_rejected' => $broken,
            ];
        }

        $creditEtb = $goodLinesForCredit !== []
            ? $this->empties->creditReturn(
                branchId: $order->branch_id,
                customerId: $order->customer_id,
                countedLines: $goodLinesForCredit,
                document: $order,
                documentNo: $order->order_no,
                user: $clerk,
            )
            : '0.00';

        return [
            'credit_etb' => $creditEtb,
            'rejected_qty' => $rejectedQty,
            'lines' => $slipLines,
        ];
    }

    public function createInvoice(
        SalesOrder $order,
        ?string $fsNumber,
        string $emptiesCreditEtb,
        User $clerk,
    ): SalesInvoice {
        if (! $this->access->can($clerk, 'sales.invoices.create', $order->branch_id)) {
            throw new AuthorizationException('You do not have permission to create sales invoices.');
        }

        if ($order->status !== SalesOrder::STATUS_RESERVED) {
            throw new DomainException("Sales order must be in reserved status before invoicing (current: {$order->status}).");
        }

        $order->loadMissing('lines');
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($order, $fsNumber, $emptiesCreditEtb, $clerk, $now): SalesInvoice {
            $invoiceNo = $this->numbers->next('sales_invoice', $order->branch_id);

            $depositTotal = BigDecimal::of('0.00');
            $depositLines = [];

            foreach ($order->lines as $ol) {
                $productRow = DB::table('products')
                    ->where('id', $ol->product_id)
                    ->first(['id', 'name', 'is_returnable']);
                if ($productRow === null || ! (bool) $productRow->is_returnable || $ol->qty_cases <= 0) {
                    continue;
                }

                $dep = $this->deposits->forCaseByProductId($ol->product_id, $now);
                $lineDep = Rounding::money($dep->grossTotal->multipliedBy($ol->qty_cases));
                if ($lineDep->isPositive()) {
                    $depositTotal = $depositTotal->plus($lineDep);
                    $depositLines[] = [
                        'product_id' => $ol->product_id,
                        'description' => "Returnable deposit — {$productRow->name}",
                        'qty' => $ol->qty_cases,
                        'unit' => 'case',
                        'unit_price' => (string) Rounding::unitPrice($dep->grossTotal),
                        'amount' => (string) $lineDep,
                    ];
                }
            }

            $goodsInclVat = Rounding::money($order->goods_incl_vat);
            $depositTotalRounded = Rounding::money($depositTotal);
            $emptiesCreditRounded = Rounding::money($emptiesCreditEtb);
            $netDue = Rounding::money($goodsInclVat->plus($depositTotalRounded)->minus($emptiesCreditRounded));

            $dueDate = null;
            if ($order->customer_id !== null) {
                $termsDays = (int) (DB::table('customers')->where('id', $order->customer_id)->value('terms_days') ?? 0);
                $dueDate = $now->addDays($termsDays)->toDateString();
            }

            /** @var SalesInvoice $invoice */
            $invoice = SalesInvoice::withoutGlobalScopes()->create([
                'invoice_no' => $invoiceNo,
                'branch_id' => $order->branch_id,
                'order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'walk_in_name' => $order->walk_in_name,
                'walk_in_id_number' => $order->walk_in_id_number,
                'channel' => $order->channel,
                'fs_number' => $fsNumber !== null && trim($fsNumber) !== '' ? trim($fsNumber) : null,
                'status' => SalesInvoice::STATUS_DRAFT,
                'goods_pre_vat' => $order->goods_pre_vat,
                'vat_total' => $order->vat_total,
                'goods_incl_vat' => (string) $goodsInclVat,
                'deposit_total' => (string) $depositTotalRounded,
                'empties_credit_total' => (string) $emptiesCreditRounded,
                'net_due' => (string) $netDue,
                'due_date' => $dueDate,
                'created_by' => $clerk->id,
            ]);

            // Line type 1: Full goods
            foreach ($order->lines as $ol) {
                SalesInvoiceLine::query()->create([
                    'sales_invoice_id' => $invoice->id,
                    'line_type' => SalesInvoiceLine::TYPE_GOODS,
                    'product_id' => $ol->product_id,
                    'qty' => $ol->qty_cases,
                    'unit' => 'case',
                    'unit_price' => $ol->unit_price_pre_vat,
                    'amount' => $ol->line_total,
                ]);
            }

            // Line type 2: Returnable deposits
            foreach ($depositLines as $dl) {
                SalesInvoiceLine::query()->create([
                    'sales_invoice_id' => $invoice->id,
                    'line_type' => SalesInvoiceLine::TYPE_DEPOSIT,
                    'product_id' => $dl['product_id'],
                    'description' => $dl['description'],
                    'qty' => $dl['qty'],
                    'unit' => $dl['unit'],
                    'unit_price' => $dl['unit_price'],
                    'amount' => $dl['amount'],
                ]);
            }

            // Line type 3: Empties credit
            if ($emptiesCreditRounded->isPositive()) {
                SalesInvoiceLine::query()->create([
                    'sales_invoice_id' => $invoice->id,
                    'line_type' => SalesInvoiceLine::TYPE_EMPTIES_CREDIT,
                    'description' => 'Empties return credit',
                    'qty' => 1,
                    'unit' => 'credit',
                    'unit_price' => (string) Rounding::unitPrice($emptiesCreditRounded),
                    'amount' => (string) $emptiesCreditRounded->negated(),
                ]);
            }

            $order->forceFill(['status' => SalesOrder::STATUS_INVOICED])->save();

            return $invoice->refresh()->load('lines');
        });
    }

    public function recordPayment(SalesInvoice $invoice, array $data, User $cashier): Payment
    {
        if (! $this->access->can($cashier, 'finance.receipts.create', $invoice->branch_id)
            && ! $this->access->can($cashier, 'sales.invoices.create', $invoice->branch_id)) {
            throw new AuthorizationException('You do not have permission to record sales payments.');
        }

        $method = (string) $data['method'];
        if (! in_array($method, Payment::METHODS, true)) {
            throw new InvalidArgumentException("Invalid payment method [{$method}]. Mobile money is not accepted.");
        }

        $amount = Rounding::money((string) $data['amount']);
        if (! $amount->isPositive()) {
            throw new InvalidArgumentException('Payment amount must be positive.');
        }

        // Method-specific rules
        if ($method === Payment::METHOD_BANK) {
            if (empty($data['bank_account_id']) || empty($data['transaction_ref'])) {
                throw new InvalidArgumentException('Bank payments require both bank_account_id and transaction_ref.');
            }
        }

        if ($method === Payment::METHOD_CHEQUE) {
            if ($invoice->customer_id === null) {
                throw new DomainException('Cheque payments are only allowed for approved account customers.');
            }
            $status = (string) DB::table('customers')->where('id', $invoice->customer_id)->value('status');
            if ($status !== 'active') {
                throw new DomainException('Cheque payments require an active approved customer account.');
            }
        }

        if ($method === Payment::METHOD_CREDIT) {
            $order = $invoice->order;
            $hasException = $order !== null && $order->credit_exception_by !== null;
            if (! $hasException) {
                $check = $this->creditPolicy->check($invoice->branch_id, $invoice->customer_id, (string) $amount);
                if (! $check->allowed) {
                    throw new DomainException('Credit blocked: '.($check->reason ?? 'Ineligible for credit.'));
                }
            }
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        // Bank payments stay unconfirmed until Finance confirms against statement
        $paymentStatus = $method === Payment::METHOD_BANK
            ? Payment::STATUS_UNCONFIRMED
            : Payment::STATUS_CONFIRMED;

        return DB::transaction(function () use ($invoice, $data, $cashier, $method, $amount, $paymentStatus, $now): Payment {
            $paymentNo = $this->numbers->next('receipt', $invoice->branch_id);

            /** @var Payment $payment */
            $payment = Payment::withoutGlobalScopes()->create([
                'branch_id' => $invoice->branch_id,
                'payment_no' => $paymentNo,
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'method' => $method,
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'transaction_ref' => isset($data['transaction_ref']) ? trim((string) $data['transaction_ref']) : null,
                'receipt_photo' => isset($data['receipt_photo']) && trim((string) $data['receipt_photo']) !== '' ? trim((string) $data['receipt_photo']) : null,
                'amount' => (string) $amount,
                'status' => $paymentStatus,
                'received_by' => $cashier->id,
                'confirmed_by' => $paymentStatus === Payment::STATUS_CONFIRMED ? $cashier->id : null,
                'confirmed_at' => $paymentStatus === Payment::STATUS_CONFIRMED ? $now : null,
                'notes' => $data['notes'] ?? null,
            ]);

            PaymentAllocation::withoutGlobalScopes()->create([
                'branch_id' => $invoice->branch_id,
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'amount' => (string) $amount,
                'allocated_at' => $now,
            ]);

            $this->updateOrderPaidState($invoice, $now, $cashier);

            if ($method === Payment::METHOD_BANK && $payment->bank_account_id !== null) {
                $this->syncBankStatementLine($payment, $invoice, $now, 'unmatched');
            }

            PaymentReceived::dispatch(
                $invoice->branch_id,
                $payment->id,
                $payment->payment_no,
                $invoice->id,
                $invoice->customer_id,
                $payment->method,
                $payment->amount,
                $payment->status,
                $cashier->id,
            );

            return $payment->refresh();
        });
    }

    public function confirmBankPayment(Payment $payment, User $financeUser): Payment
    {
        if (! $this->access->can($financeUser, 'finance.receipts.post', $payment->branch_id)
            && ! $this->access->can($financeUser, 'sales.invoices.approve', $payment->branch_id)) {
            throw new AuthorizationException('Only Finance or an authorized approver may confirm bank payments.');
        }

        if ($payment->status === Payment::STATUS_CONFIRMED) {
            return $payment;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($payment, $financeUser, $now): Payment {
            $payment->forceFill([
                'status' => Payment::STATUS_CONFIRMED,
                'confirmed_by' => $financeUser->id,
                'confirmed_at' => $now,
            ])->save();

            if ($payment->invoice !== null) {
                $this->updateOrderPaidState($payment->invoice, $now, $financeUser);
            }

            if ($payment->method === Payment::METHOD_BANK && $payment->bank_account_id !== null) {
                $this->syncBankStatementLine($payment, $payment->invoice, $now, 'matched', $financeUser->id);
            }

            PaymentConfirmed::dispatch(
                $payment->branch_id,
                $payment->id,
                $payment->payment_no,
                $payment->invoice_id,
                $payment->method,
                $payment->amount,
                $financeUser->id,
            );

            return $payment->refresh();
        });
    }

    private function syncBankStatementLine(
        Payment $payment,
        ?SalesInvoice $invoice,
        CarbonImmutable $now,
        string $status,
        ?int $matchedBy = null,
    ): void {
        if ($payment->bank_account_id === null) {
            return;
        }

        $reference = ($payment->transaction_ref !== null && $payment->transaction_ref !== '')
            ? $payment->transaction_ref
            : $payment->payment_no;

        $existing = DB::table('bank_statement_lines')
            ->where('branch_id', $payment->branch_id)
            ->where('bank_account_id', $payment->bank_account_id)
            ->where('reference', $reference)
            ->first(['id', 'status']);

        if ($existing !== null) {
            if ($status === 'matched' && $existing->status !== 'matched') {
                DB::table('bank_statement_lines')
                    ->where('id', $existing->id)
                    ->update([
                        'status' => 'matched',
                        'matched_at' => $now,
                        'matched_by' => $matchedBy,
                        'updated_at' => $now,
                    ]);
            }

            return;
        }

        $senderName = 'Walk-in Customer';
        if ($payment->customer_id !== null) {
            $customerName = DB::table('customers')->where('id', $payment->customer_id)->value('name');
            if (is_string($customerName) && $customerName !== '') {
                $senderName = $customerName;
            }
        } elseif ($invoice !== null && is_string($invoice->walk_in_name) && trim($invoice->walk_in_name) !== '') {
            $senderName = trim($invoice->walk_in_name);
        }

        $amount = (string) Rounding::money($payment->amount);

        DB::table('bank_statement_lines')->insert([
            'branch_id' => $payment->branch_id,
            'bank_account_id' => $payment->bank_account_id,
            'sender_name' => $senderName,
            'statement_date' => $now->toDateString(),
            'reference' => $reference,
            'description' => $invoice !== null
                ? "Sales Payment {$payment->payment_no} (Invoice {$invoice->invoice_no})"
                : "Sales Payment {$payment->payment_no}",
            'amount' => $amount,
            'credit' => $amount,
            'debit' => '0.00',
            'status' => $status,
            'matched_at' => $status === 'matched' ? $now : null,
            'matched_by' => $status === 'matched' ? $matchedBy : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function approveUnconfirmedBankReleaseException(SalesOrder $order, string $reason, User $manager): SalesOrder
    {
        if (! $this->access->can($manager, 'sales.orders.approve', $order->branch_id)) {
            throw new AuthorizationException('Manager approval is required for an unconfirmed bank release exception.');
        }

        $allowed = (bool) ($this->settings->get('allow_unconfirmed_bank_release', $order->branch_id) ?? false);
        if (! $allowed) {
            throw new DomainException('Unconfirmed bank payment release is disabled by setting [allow_unconfirmed_bank_release].');
        }

        if ($order->created_by === $manager->id) {
            throw new DomainException('A different manager must approve the unconfirmed bank release exception.');
        }

        $order->forceFill([
            'unconfirmed_bank_exception_by' => $manager->id,
            'unconfirmed_bank_exception_reason' => trim($reason),
        ])->save();

        $this->audit->record(
            action: 'unconfirmed_bank_release_exception',
            auditable: $order,
            oldValues: [],
            newValues: ['approved_by' => $manager->id, 'reason' => trim($reason)],
            actor: $manager,
        );

        return $order->refresh();
    }

    public function approveCreditException(SalesOrder $order, string $reason, User $manager): SalesOrder
    {
        if (! $this->access->can($manager, 'sales.orders.approve', $order->branch_id)
            && ! $this->access->can($manager, 'credit.limits.approve', $order->branch_id)) {
            throw new AuthorizationException('Manager approval is required for a credit exception.');
        }

        if ($order->created_by === $manager->id) {
            throw new DomainException('Credit exception must be approved by a different user than the order creator.');
        }

        $order->forceFill([
            'credit_exception_by' => $manager->id,
            'credit_exception_reason' => trim($reason),
        ])->save();

        $this->audit->record(
            action: 'credit_exception_approved',
            auditable: $order,
            oldValues: [],
            newValues: ['approved_by' => $manager->id, 'reason' => trim($reason)],
            actor: $manager,
        );

        return $order->refresh();
    }

    public function releaseOrder(SalesOrder $order, array $releaseData, User $actor): array
    {
        /** @var SalesInvoice|null $invoice */
        $invoice = SalesInvoice::withoutGlobalScopes()
            ->where('order_id', $order->id)
            ->latest('id')
            ->first();

        if ($invoice === null) {
            throw new DomainException('Order must be invoiced before release.');
        }

        // 1. Payment / Credit release gate: NO release without confirmed payment or approved credit (or allowed bank exception)
        $this->assertPaymentClearedForRelease($order, $invoice);

        // 2. Collector guard (authorised_collectors + ID check tick)
        $this->collectorGuard->assertAuthorised(
            order: $order,
            collectorName: $releaseData['collector_name'] ?? null,
            collectorIdNumber: $releaseData['collector_id_number'] ?? null,
            idChecked: (bool) $releaseData['id_checked'],
        );

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($order, $invoice, $releaseData, $actor, $now): array {
            // 3. Pick list creation via contract (Module 10 implements; default auto-verifies only when demo_instant_dispatch is on)
            $pickResult = $this->pickLists->createForOrder(
                new SalesOrderPickRequestDTO(
                    branchId: $order->branch_id,
                    salesOrderId: $order->id,
                    orderNo: $order->order_no,
                    truckRouteRef: $releaseData['vehicle_plate'] ?? null,
                    allocations: $order->reservation_allocations ?? [],
                ),
                $actor,
            );
            if ($pickResult->status !== 'verified' && ! in_array($order->status, [SalesOrder::STATUS_VERIFIED, SalesOrder::STATUS_LOADED], true)) {
                throw new DomainException("Pick list {$pickResult->pickListRef} is pending physical picking and verification (demo_instant_dispatch is off).");
            }

            // 4. Customer delivery note signoff
            $signerName = $releaseData['customer_signer_name'] ?? $releaseData['collector_name'] ?? $order->walk_in_name ?? 'Customer';
            $this->signoffs->recordDriverSignoff($invoice, $order->branch_id, (string) $signerName, true, $actor);

            // 5. Issue reserved FEFO stock via StockService::issue
            $docRef = StockDocumentRef::fromModel($invoice, $invoice->invoice_no, $actor, 'Depot sale goods release', $now);
            foreach ($order->reservation_allocations ?? [] as $alloc) {
                $this->stock->issue(
                    productId: (int) $alloc['product_id'],
                    batchId: (int) $alloc['batch_id'],
                    locationId: (int) $alloc['location_id'],
                    qty: (int) $alloc['qty_units'],
                    document: $docRef,
                    fromStatus: StockStatus::RESERVED,
                );
            }

            // 6. Post sales invoice (immutable after posting)
            if ($invoice->status === SalesInvoice::STATUS_DRAFT) {
                $invoice->post($actor);
                SalesInvoicePosted::dispatch(
                    $invoice->branch_id,
                    $invoice->id,
                    $invoice->invoice_no,
                    $invoice->customer_id,
                    $invoice->goods_pre_vat,
                    $invoice->vat_total,
                    $invoice->deposit_total,
                    $invoice->empties_credit_total,
                    $invoice->net_due,
                    $actor->id,
                );
            }

            // 7. Update customer empties balance for returnable cases sent out
            $order->loadMissing('lines');
            $productLines = $order->lines->map(static fn (SalesOrderLine $l): array => [
                'product_id' => $l->product_id,
                'qty_cases' => $l->qty_cases,
            ])->values()->all();

            $this->empties->issueWithSale(
                branchId: $order->branch_id,
                customerId: $order->customer_id,
                productLines: $productLines,
                document: $invoice,
                documentNo: $invoice->invoice_no,
                user: $actor,
            );

            // 8. Issue gate pass header (Module 10 owns full gate dispatch lifecycle)
            $branchCode = (string) (DB::table('branches')->where('id', $order->branch_id)->value('code') ?? 'BR');
            $passSeq = GatePass::withoutGlobalScopes()->where('branch_id', $order->branch_id)->count() + 1;
            $passNo = sprintf('GP-%s-%s-%06d', $branchCode, $now->format('Y'), $passSeq);

            /** @var GatePass $gatePass */
            $gatePass = GatePass::withoutGlobalScopes()->create([
                'branch_id' => $order->branch_id,
                'pass_no' => $passNo,
                'sales_order_id' => $order->id,
                'sales_invoice_id' => $invoice->id,
                'customer_id' => $order->customer_id,
                'walk_in_name' => $order->walk_in_name,
                'vehicle_plate' => $releaseData['vehicle_plate'] ?? null,
                'status' => GatePass::STATUS_EXITED,
                'issued_by' => $actor->id,
                'issued_at' => $now,
                'exited_by' => $releaseData['security_officer_id'] ?? $actor->id,
                'exited_at' => $now,
            ]);

            $order->forceFill(['status' => SalesOrder::STATUS_RELEASED])->save();

            if ($order->queue_ticket_id !== null) {
                QueueTicket::withoutGlobalScopes()
                    ->where('id', $order->queue_ticket_id)
                    ->update(['status' => QueueTicket::STATUS_COMPLETED]);
            }

            SaleReleased::dispatch(
                $order->branch_id,
                $order->id,
                $order->order_no,
                $invoice->id,
                $gatePass->id,
                $gatePass->pass_no,
                $order->customer_id,
                $actor->id,
            );

            return [
                'order' => $order->refresh(),
                'invoice' => $invoice->refresh(),
                'gate_pass' => $gatePass,
            ];
        });
    }

    public function uncollectedPaidOrders(int $branchId, bool $onlyOverdue = false): array
    {
        $query = SalesOrder::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('status', SalesOrder::STATUS_PAID)
            ->orderBy('paid_at');

        if ($onlyOverdue) {
            $limitHours = max(1, (int) ($this->settings->get('uncollected_order_hours', $branchId) ?? 24));
            $cutoff = CarbonImmutable::now('Africa/Addis_Ababa')->subHours($limitHours);
            $query->whereNotNull('paid_at')->where('paid_at', '<=', $cutoff);
        }

        return $query->get()->all();
    }

    public function voidOrder(SalesOrder $order, string $reason, User $requester, User $supervisor): SalesOrder
    {
        if (! $this->access->can($supervisor, 'sales.orders.approve', $order->branch_id)
            && ! $this->access->can($supervisor, 'sales.invoices.reverse', $order->branch_id)) {
            throw new AuthorizationException('Supervisor approval is required to void a sales order.');
        }

        if ($requester->id === $supervisor->id || $order->created_by === $supervisor->id) {
            throw new DomainException('SoD Rule 9: Order creator/requester cannot approve their own void/reversal.');
        }

        if ($order->status === SalesOrder::STATUS_VOID) {
            return $order;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($order, $reason, $requester, $supervisor, $now): SalesOrder {
            $chainKey = "sales_void:{$order->id}";
            $this->sod->assertAndRecord($requester, SodActions::REVERSAL_CREATE, $chainKey, $order);
            $this->sod->assertAndRecord($supervisor, SodActions::REVERSAL_APPROVE, $chainKey, $order);

            // Release any still-reserved stock allocations if not yet released
            if (! in_array($order->status, [SalesOrder::STATUS_RELEASED, SalesOrder::STATUS_CLOSED], true)
                && ! empty($order->reservation_allocations)) {
                $docRef = StockDocumentRef::fromModel($order, $order->order_no, $supervisor, "Void release: {$reason}", $now);
                foreach ($order->reservation_allocations as $alloc) {
                    $this->stock->changeStatus(
                        productId: (int) $alloc['product_id'],
                        batchId: (int) $alloc['batch_id'],
                        locationId: (int) $alloc['location_id'],
                        fromStatus: StockStatus::RESERVED,
                        toStatus: StockStatus::AVAILABLE,
                        qty: (int) $alloc['qty_units'],
                        document: $docRef,
                    );
                }
            }

            $order->forceFill([
                'status' => SalesOrder::STATUS_VOID,
                'voided_by' => $requester->id,
                'void_approved_by' => $supervisor->id,
                'void_reason' => trim($reason),
                'voided_at' => $now,
            ])->save();

            // Mark draft invoice void (or record void metadata on posted invoice via reversal)
            $invoice = SalesInvoice::withoutGlobalScopes()->where('order_id', $order->id)->latest('id')->first();
            if ($invoice !== null && $invoice->status === SalesInvoice::STATUS_DRAFT) {
                $invoice->forceFill([
                    'status' => SalesInvoice::STATUS_VOID,
                    'void_requested_by' => $requester->id,
                    'void_approved_by' => $supervisor->id,
                    'void_reason' => trim($reason),
                ])->save();
            }

            return $order->refresh();
        });
    }

    public function adjustForShortPick(
        int $salesOrderId,
        int $productId,
        int $shortUnits,
        string $shortReason,
        User $actor,
    ): void {
        if ($shortUnits <= 0) {
            return;
        }

        /** @var SalesOrder|null $order */
        $order = SalesOrder::withoutGlobalScopes()->with('lines')->find($salesOrderId);
        if ($order === null) {
            return;
        }

        DB::transaction(function () use ($order, $productId, $shortUnits, $shortReason, $actor): void {
            $noteLine = "Short-pick on product #{$productId}: -{$shortUnits} units (reason: {$shortReason}).";
            $order->forceFill([
                'notes' => trim(($order->notes ? $order->notes."\n" : '').$noteLine),
            ])->save();

            /** @var SalesInvoice|null $invoice */
            $invoice = SalesInvoice::withoutGlobalScopes()
                ->where('order_id', $order->id)
                ->latest('id')
                ->first();

            if ($invoice !== null) {
                $unitsPerCase = max(1, (int) (DB::table('products')->where('id', $productId)->value('units_per_case') ?? 24));
                $orderLine = $order->lines->firstWhere('product_id', $productId);
                $unitPricePreVat = $orderLine !== null ? BigDecimal::of($orderLine->unit_price_pre_vat) : BigDecimal::of('0.0000');
                $shortCases = BigDecimal::of((string) $shortUnits)->dividedBy($unitsPerCase, 6, RoundingMode::HalfUp);
                $shortPreVat = Rounding::money($unitPricePreVat->multipliedBy($shortCases));
                $vatRateRaw = $this->settings->get('vat_rate', $order->branch_id);
                $vatRate = is_numeric($vatRateRaw) ? BigDecimal::of((string) $vatRateRaw) : BigDecimal::of('15');
                $shortVat = Rounding::money($shortPreVat->multipliedBy($vatRate)->dividedBy(100, 6, RoundingMode::HalfUp));
                $shortCredit = Rounding::money($shortPreVat->plus($shortVat));

                if ($invoice->status === SalesInvoice::STATUS_DRAFT && $shortCredit->isPositive()) {
                    SalesInvoiceLine::query()->create([
                        'sales_invoice_id' => $invoice->id,
                        'line_type' => SalesInvoiceLine::TYPE_GOODS,
                        'product_id' => $productId,
                        'description' => "Short-pick credit ({$shortReason}): -{$shortUnits} units",
                        'qty' => -$shortUnits,
                        'unit' => 'unit',
                        'unit_price' => (string) Rounding::unitPrice($unitPricePreVat),
                        'amount' => (string) $shortCredit->negated(),
                    ]);

                    $invoice->forceFill([
                        'goods_pre_vat' => (string) Rounding::money(BigDecimal::of($invoice->goods_pre_vat)->minus($shortPreVat)),
                        'vat_total' => (string) Rounding::money(BigDecimal::of($invoice->vat_total)->minus($shortVat)),
                        'goods_incl_vat' => (string) Rounding::money(BigDecimal::of($invoice->goods_incl_vat)->minus($shortCredit)),
                        'net_due' => (string) Rounding::money(BigDecimal::of($invoice->net_due)->minus($shortCredit)),
                    ])->save();
                }

                $this->audit->record(
                    action: 'short_pick_invoice_adjustment',
                    auditable: $invoice,
                    oldValues: [],
                    newValues: [
                        'sales_order_id' => $order->id,
                        'product_id' => $productId,
                        'short_units' => $shortUnits,
                        'short_reason' => $shortReason,
                        'credit_etb' => (string) $shortCredit,
                    ],
                    actor: $actor,
                );
            }

            // Notify Order Desk & Sales Manager
            $roleIds = DB::table('roles')->whereIn('name', ['Order Desk', 'Sales Manager'])->pluck('id')->all();
            $userIds = DB::table('role_assignments')
                ->whereIn('role_id', $roleIds)
                ->where(static function ($q) use ($order): void {
                    $q->where('branch_id', $order->branch_id)->orWhereNull('branch_id');
                })
                ->pluck('user_id')
                ->unique()
                ->all();

            $recipients = User::query()->whereIn('id', $userIds)->get();
            if ($recipients->isNotEmpty()) {
                $this->notifications->notify(
                    recipients: $recipients,
                    title: "Short-pick on {$order->order_no}",
                    body: $noteLine,
                    meta: ['sales_order_id' => $order->id, 'product_id' => $productId, 'short_units' => $shortUnits, 'short_reason' => $shortReason],
                );
            }
        });
    }

    public function createVanCreditInvoice(array $payload, User $actor): array
    {
        $branchId = $payload['branch_id'];
        $customerId = $payload['customer_id'];
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($payload, $actor, $branchId, $customerId, $now): array {
            $invoiceNo = $this->numbers->next('sales_invoice', $branchId);
            $termsDays = (int) (DB::table('customers')->where('id', $customerId)->value('terms_days') ?? 0);

            /** @var SalesInvoice $invoice */
            $invoice = SalesInvoice::withoutGlobalScopes()->create([
                'invoice_no' => $invoiceNo,
                'branch_id' => $branchId,
                'order_id' => null,
                'customer_id' => $customerId,
                'channel' => SalesInvoice::CHANNEL_VAN_CREDIT,
                'fs_number' => $payload['supporting_invoice_no'] ?? null,
                'status' => SalesInvoice::STATUS_DRAFT,
                'goods_pre_vat' => $payload['goods_pre_vat'],
                'vat_total' => $payload['vat_total'],
                'goods_incl_vat' => $payload['goods_incl_vat'],
                'deposit_total' => $payload['deposit_total'],
                'empties_credit_total' => $payload['empties_credit_total'],
                'net_due' => $payload['net_due'],
                'due_date' => $now->addDays($termsDays)->toDateString(),
                'created_by' => $actor->id,
                'notes' => $payload['notes'] ?? 'Van credit sale declaration',
            ]);

            $invoice->post($actor);

            SalesInvoicePosted::dispatch(
                $invoice->branch_id,
                $invoice->id,
                $invoice->invoice_no,
                $invoice->customer_id,
                $invoice->goods_pre_vat,
                $invoice->vat_total,
                $invoice->deposit_total,
                $invoice->empties_credit_total,
                $invoice->net_due,
                $actor->id,
            );

            return [
                'invoice_id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no,
            ];
        });
    }

    private function assertPaymentClearedForRelease(SalesOrder $order, SalesInvoice $invoice): void
    {
        $netDue = Rounding::money($invoice->net_due);
        if (! $netDue->isPositive()) {
            return; // Net due <= 0 (fully covered by empties credit)
        }

        $confirmedPaid = BigDecimal::of((string) (Payment::withoutGlobalScopes()
            ->where('invoice_id', $invoice->id)
            ->where('status', Payment::STATUS_CONFIRMED)
            ->sum('amount') ?: '0'));

        if ($confirmedPaid->isGreaterThanOrEqualTo($netDue)) {
            return;
        }

        // Check if unconfirmed bank payment covers the balance AND a manager exception was approved
        $unconfirmedBank = BigDecimal::of((string) (Payment::withoutGlobalScopes()
            ->where('invoice_id', $invoice->id)
            ->where('method', Payment::METHOD_BANK)
            ->where('status', Payment::STATUS_UNCONFIRMED)
            ->sum('amount') ?: '0'));

        if ($unconfirmedBank->isPositive() && $confirmedPaid->plus($unconfirmedBank)->isGreaterThanOrEqualTo($netDue)) {
            $allowSetting = (bool) ($this->settings->get('allow_unconfirmed_bank_release', $order->branch_id) ?? false);
            if ($allowSetting && $order->unconfirmed_bank_exception_by !== null) {
                return;
            }

            throw new DomainException('Goods cannot be released on an unconfirmed bank payment until Finance confirms it against the statement.');
        }

        throw new DomainException("No release without full confirmed payment or approved credit (due: {$netDue} ETB, confirmed: {$confirmedPaid} ETB).");
    }

    private function updateOrderPaidState(SalesInvoice $invoice, CarbonImmutable $now, ?User $actor = null): void
    {
        $netDue = Rounding::money($invoice->net_due);
        $confirmedPaid = BigDecimal::of((string) (Payment::withoutGlobalScopes()
            ->where('invoice_id', $invoice->id)
            ->where('status', Payment::STATUS_CONFIRMED)
            ->sum('amount') ?: '0'));

        if ($confirmedPaid->isGreaterThanOrEqualTo($netDue)) {
            $order = $invoice->order;
            if ($order !== null && $order->status === SalesOrder::STATUS_INVOICED) {
                $order->forceFill([
                    'status' => SalesOrder::STATUS_PAID,
                    'paid_at' => $now,
                ])->save();
            }

            if ($invoice->status === SalesInvoice::STATUS_DRAFT) {
                $invoice->post($actor);
                SalesInvoicePosted::dispatch(
                    $invoice->branch_id,
                    $invoice->id,
                    $invoice->invoice_no,
                    $invoice->customer_id,
                    $invoice->goods_pre_vat,
                    $invoice->vat_total,
                    $invoice->deposit_total,
                    $invoice->empties_credit_total,
                    $invoice->net_due,
                    $actor?->id ?? 0,
                );
            }
        }
    }
}
