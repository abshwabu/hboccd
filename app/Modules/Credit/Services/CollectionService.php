<?php

namespace App\Modules\Credit\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Models\Cheque;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class CollectionService implements CollectionServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly CreditControlServiceContract $creditControl,
    ) {}

    public function recordReceipt(
        int $branchId,
        int $customerId,
        string $method,
        string $amount,
        User $cashier,
        array $options = [],
    ): array {
        if (! in_array($method, ['cash', 'bank', 'cheque'], true)) {
            throw new DomainException("Unsupported collection receipt method [{$method}]. Use cash, bank, or cheque.");
        }

        $amtDec = Rounding::money($amount);
        if ($amtDec->compareTo(BigDecimal::zero()) <= 0) {
            throw new DomainException('Receipt amount must be greater than zero.');
        }

        if ($method === 'bank' && (empty($options['bank_account_id']) || empty($options['transaction_ref']))) {
            throw new DomainException('Bank receipts require bank_account_id and transaction_ref.');
        }

        if ($method === 'cheque' && (empty($options['cheque_no']) || empty($options['bank']) || empty($options['due_date']))) {
            throw new DomainException('Cheque receipts require cheque_no, bank, and due_date.');
        }

        $manualAllocations = $options['manual_allocations'] ?? null;
        $allocationReason = $options['allocation_reason'] ?? null;
        if ($manualAllocations !== null && $manualAllocations !== [] && trim((string) $allocationReason) === '') {
            throw new DomainException('Manual payment allocation requires an allocation_reason.');
        }

        return DB::transaction(function () use ($branchId, $customerId, $method, $amtDec, $cashier, $options, $manualAllocations, $allocationReason): array {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $paymentNo = $this->numbers->next('receipt', $branchId);
            $status = $method === 'bank' ? 'unconfirmed' : 'confirmed';

            $paymentId = (int) DB::table('payments')->insertGetId([
                'payment_no' => $paymentNo,
                'branch_id' => $branchId,
                'customer_id' => $customerId,
                'invoice_id' => null,
                'method' => $method,
                'bank_account_id' => $options['bank_account_id'] ?? null,
                'transaction_ref' => $options['transaction_ref'] ?? null,
                'amount' => (string) $amtDec,
                'status' => $status,
                'received_by' => $cashier->id,
                'confirmed_by' => $status === 'confirmed' ? $cashier->id : null,
                'confirmed_at' => $status === 'confirmed' ? $now : null,
                'notes' => $options['notes'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($method === 'bank' && ! empty($options['bank_account_id'])) {
                $bankAccountId = (int) $options['bank_account_id'];
                $reference = ! empty($options['transaction_ref']) ? trim((string) $options['transaction_ref']) : $paymentNo;
                $exists = DB::table('bank_statement_lines')
                    ->where('branch_id', $branchId)
                    ->where('bank_account_id', $bankAccountId)
                    ->where('reference', $reference)
                    ->exists();

                if (! $exists) {
                    $customerName = (string) (DB::table('customers')->where('id', $customerId)->value('name') ?? "Customer #{$customerId}");
                    DB::table('bank_statement_lines')->insert([
                        'branch_id' => $branchId,
                        'bank_account_id' => $bankAccountId,
                        'sender_name' => $customerName,
                        'statement_date' => $now->toDateString(),
                        'reference' => $reference,
                        'description' => "Customer Collection {$paymentNo}",
                        'amount' => (string) $amtDec,
                        'credit' => (string) $amtDec,
                        'debit' => '0.00',
                        'status' => 'unmatched',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            $chequeId = null;
            if ($method === 'cheque') {
                /** @var Cheque $cheque */
                $cheque = Cheque::withoutGlobalScopes()->create([
                    'branch_id' => $branchId,
                    'customer_id' => $customerId,
                    'payment_id' => $paymentId,
                    'cheque_no' => (string) $options['cheque_no'],
                    'bank' => (string) $options['bank'],
                    'amount' => (string) $amtDec,
                    'received_at' => $now,
                    'due_date' => (string) $options['due_date'],
                    'status' => Cheque::STATUS_RECEIVED,
                    'recorded_by' => $cashier->id,
                ]);
                $chequeId = $cheque->id;
            }

            $allocations = [];
            $allocatedTotal = BigDecimal::of('0.00');

            // Bank receipts wait for Finance confirmation before allocating
            if ($status === 'confirmed') {
                [$allocations, $allocatedTotal] = $this->allocatePayment(
                    $branchId,
                    $customerId,
                    $paymentId,
                    $amtDec,
                    $manualAllocations,
                    $allocationReason,
                    $now,
                );

                $this->creditControl->unblockOnPayment($branchId, $customerId, $now);
            }

            return [
                'payment_id' => $paymentId,
                'payment_no' => $paymentNo,
                'status' => $status,
                'cheque_id' => $chequeId,
                'allocated_total' => (string) Rounding::money($allocatedTotal),
                'allocations' => $allocations,
            ];
        });
    }

    public function confirmBankReceipt(int $paymentId, User $financeUser): array
    {
        $payment = DB::table('payments')->where('id', $paymentId)->first();
        if ($payment === null) {
            throw new DomainException("Payment #{$paymentId} not found.");
        }

        $branchId = (int) $payment->branch_id;
        if (! $this->access->can($financeUser, 'finance.receipts.approve', $branchId)
            && ! $this->access->can($financeUser, 'finance.receipts.post', $branchId)
            && ! $this->access->can($financeUser, 'credit.accounts.approve', $branchId)) {
            throw new AuthorizationException('You do not have permission to confirm bank receipts.');
        }

        if ($payment->status !== 'unconfirmed') {
            throw new DomainException("Payment {$payment->payment_no} is not unconfirmed (current status: {$payment->status}).");
        }

        return DB::transaction(function () use ($payment, $branchId, $financeUser): array {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $customerId = (int) $payment->customer_id;
            $amtDec = Rounding::money((string) $payment->amount);

            DB::table('payments')
                ->where('id', $payment->id)
                ->update([
                    'status' => 'confirmed',
                    'confirmed_by' => $financeUser->id,
                    'confirmed_at' => $now,
                    'updated_at' => $now,
                ]);

            [$allocations, $allocatedTotal] = $this->allocatePayment(
                $branchId,
                $customerId,
                (int) $payment->id,
                $amtDec,
                null,
                null,
                $now,
            );

            $this->creditControl->unblockOnPayment($branchId, $customerId, $now);

            return [
                'payment_id' => (int) $payment->id,
                'status' => 'confirmed',
                'allocated_total' => (string) Rounding::money($allocatedTotal),
                'allocations' => $allocations,
            ];
        });
    }

    public function depositCheque(Cheque $cheque, User $actor): Cheque
    {
        if ($cheque->status !== Cheque::STATUS_RECEIVED) {
            throw new DomainException("Only received cheques can be deposited (current status: {$cheque->status}).");
        }

        $cheque->forceFill([
            'status' => Cheque::STATUS_DEPOSITED,
            'deposited_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $cheque->refresh();
    }

    public function clearCheque(Cheque $cheque, User $actor): Cheque
    {
        if (! in_array($cheque->status, [Cheque::STATUS_RECEIVED, Cheque::STATUS_DEPOSITED], true)) {
            throw new DomainException("Cheque cannot be cleared from status [{$cheque->status}].");
        }

        $cheque->forceFill([
            'status' => Cheque::STATUS_CLEARED,
            'cleared_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $cheque->refresh();
    }

    public function bounceCheque(Cheque $cheque, string $reason, User $actor, bool $blockCustomer = true): Cheque
    {
        if ($cheque->status === Cheque::STATUS_BOUNCED) {
            throw new DomainException("Cheque {$cheque->cheque_no} is already marked bounced.");
        }

        return DB::transaction(function () use ($cheque, $reason, $blockCustomer): Cheque {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');

            $cheque->forceFill([
                'status' => Cheque::STATUS_BOUNCED,
                'bounced_at' => $now,
                'bounce_reason' => trim($reason),
            ])->save();

            if ($cheque->payment_id !== null) {
                DB::table('payment_allocations')
                    ->where('payment_id', $cheque->payment_id)
                    ->delete();

                DB::table('payments')
                    ->where('id', $cheque->payment_id)
                    ->update([
                        'status' => 'reversed',
                        'notes' => "Reversed due to bounced cheque {$cheque->cheque_no}: {$reason}",
                        'updated_at' => $now,
                    ]);
            }

            if ($blockCustomer) {
                DB::table('customers')
                    ->where('id', $cheque->customer_id)
                    ->update(['credit_blocked_at' => $now, 'updated_at' => $now]);
            }

            return $cheque->refresh();
        });
    }

    public function activeCollectors(int $customerId): array
    {
        return DB::table('authorised_collectors')
            ->where('customer_id', $customerId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'id_number', 'phone'])
            ->map(static fn (object $c): array => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'id_number' => $c->id_number !== null ? (string) $c->id_number : null,
                'phone' => $c->phone !== null ? (string) $c->phone : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{invoice_id: int, amount: string}>|null  $manualAllocations
     * @return array{0: list<array{invoice_id: int, amount: string}>, 1: BigDecimal}
     */
    private function allocatePayment(
        int $branchId,
        int $customerId,
        int $paymentId,
        BigDecimal $remaining,
        ?array $manualAllocations,
        ?string $allocationReason,
        CarbonImmutable $now,
    ): array {
        $allocations = [];
        $allocatedTotal = BigDecimal::of('0.00');

        if ($manualAllocations !== null && $manualAllocations !== []) {
            foreach ($manualAllocations as $m) {
                $allocAmt = Rounding::money($m['amount']);
                if ($allocAmt->compareTo(BigDecimal::zero()) <= 0) {
                    continue;
                }
                if ($allocAmt->isGreaterThan($remaining)) {
                    throw new DomainException('Manual allocation total exceeds receipt amount.');
                }

                DB::table('payment_allocations')->insert([
                    'branch_id' => $branchId,
                    'payment_id' => $paymentId,
                    'invoice_id' => (int) $m['invoice_id'],
                    'amount' => (string) $allocAmt,
                    'allocated_at' => $now,
                    'allocation_reason' => $allocationReason,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $allocations[] = ['invoice_id' => (int) $m['invoice_id'], 'amount' => (string) $allocAmt];
                $allocatedTotal = $allocatedTotal->plus($allocAmt);
                $remaining = $remaining->minus($allocAmt);
            }

            return [$allocations, $allocatedTotal];
        }

        // Default: allocate to oldest open invoices first (posted_at ASC, id ASC)
        $openInvoices = DB::table('sales_invoices')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', 'posted')
            ->orderBy('posted_at')
            ->orderBy('id')
            ->get(['id', 'net_due']);

        foreach ($openInvoices as $inv) {
            if ($remaining->compareTo(BigDecimal::zero()) <= 0) {
                break;
            }

            $directPaid = DB::table('payments')
                ->where('invoice_id', $inv->id)
                ->whereIn('status', ['confirmed', 'posted'])
                ->sum('amount');

            $allocPaid = DB::table('payment_allocations')
                ->where('invoice_id', $inv->id)
                ->sum('amount');

            $paid = BigDecimal::of((string) ($directPaid ?: '0'))->plus(BigDecimal::of((string) ($allocPaid ?: '0')));
            $outstanding = Rounding::money(BigDecimal::of((string) $inv->net_due)->minus($paid));

            if ($outstanding->compareTo(BigDecimal::zero()) <= 0) {
                continue;
            }

            $toAllocate = $remaining->compareTo($outstanding) <= 0 ? $remaining : $outstanding;
            $toAllocate = Rounding::money($toAllocate);

            DB::table('payment_allocations')->insert([
                'branch_id' => $branchId,
                'payment_id' => $paymentId,
                'invoice_id' => (int) $inv->id,
                'amount' => (string) $toAllocate,
                'allocated_at' => $now,
                'allocation_reason' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $allocations[] = ['invoice_id' => (int) $inv->id, 'amount' => (string) $toAllocate];
            $allocatedTotal = $allocatedTotal->plus($toAllocate);
            $remaining = $remaining->minus($toAllocate);
        }

        return [$allocations, $allocatedTotal];
    }
}
