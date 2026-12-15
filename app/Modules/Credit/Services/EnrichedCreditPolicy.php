<?php

namespace App\Modules\Credit\Services;

use App\Modules\Credit\Models\CreditException;
use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Sales\DTOs\CreditCheckResultDTO;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class EnrichedCreditPolicy implements CreditPolicyContract
{
    public function __construct(
        private readonly CreditControlService $control,
    ) {}

    public function check(
        int $branchId,
        ?int $customerId,
        string $amount,
        ?CarbonInterface $asOf = null,
    ): CreditCheckResultDTO {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        if ($customerId === null) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: 'Walk-in customers cannot purchase on credit. Collect cash, bank, or cheque payment.',
                openExposure: '0.00',
                creditLimit: '0.00',
                overdueCount: 0,
            );
        }

        $customer = DB::table('customers')
            ->where('id', $customerId)
            ->where('branch_id', $branchId)
            ->first(['id', 'type', 'status', 'credit_limit', 'terms_days', 'credit_blocked_at']);

        if ($customer === null || $customer->type !== 'account' || $customer->status !== 'active') {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: 'Customer account is not active for credit sales.',
                openExposure: '0.00',
                creditLimit: '0.00',
                overdueCount: 0,
            );
        }

        $creditLimit = Rounding::money((string) $customer->credit_limit);
        $termsDays = max(0, (int) $customer->terms_days);
        $newAmount = Rounding::money($amount);

        // Compute open exposure = unpaid posted invoices
        $invoices = DB::table('sales_invoices')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', 'posted')
            ->get(['id', 'net_due']);

        $openExposure = BigDecimal::of('0.00');
        foreach ($invoices as $inv) {
            $directPaid = DB::table('payments')
                ->where('invoice_id', $inv->id)
                ->whereIn('status', ['confirmed', 'posted'])
                ->sum('amount');

            $allocPaid = DB::table('payment_allocations')
                ->where('invoice_id', $inv->id)
                ->sum('amount');

            $paid = BigDecimal::of((string) ($directPaid ?: '0'))->plus(BigDecimal::of((string) ($allocPaid ?: '0')));
            $outstanding = BigDecimal::of((string) $inv->net_due)->minus($paid);
            if ($outstanding->compareTo(BigDecimal::zero()) > 0) {
                $openExposure = $openExposure->plus($outstanding);
            }
        }
        $openExposure = Rounding::money($openExposure);

        $overdueCount = $this->control->countOverdueInvoices($branchId, $customerId, $termsDays, $now);

        // Check for an active approved credit exception
        /** @var CreditException|null $exception */
        $exception = CreditException::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', CreditException::STATUS_APPROVED)
            ->whereNull('consumed_at')
            ->where('expires_at', '>=', $now)
            ->orderBy('id')
            ->first();

        // Instant auto-block when any invoice is overdue at invoice time
        if ($overdueCount > 0 && $exception === null) {
            if ($customer->credit_blocked_at === null) {
                DB::table('customers')
                    ->where('id', $customerId)
                    ->update(['credit_blocked_at' => $now, 'updated_at' => $now]);
            }

            return new CreditCheckResultDTO(
                allowed: false,
                reason: "Credit blocked: customer has {$overdueCount} overdue invoice(s) past {$termsDays}-day terms. Collect overdue payment or obtain a manager credit exception.",
                openExposure: (string) $openExposure,
                creditLimit: (string) $creditLimit,
                overdueCount: $overdueCount,
            );
        }

        if ($customer->credit_blocked_at !== null && $exception === null) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: 'Credit blocked: customer account is currently credit-blocked. Collect overdue payment or obtain a manager credit exception.',
                openExposure: (string) $openExposure,
                creditLimit: (string) $creditLimit,
                overdueCount: $overdueCount,
            );
        }

        $projectedExposure = Rounding::money($openExposure->plus($newAmount));
        if ($projectedExposure->isGreaterThan($creditLimit) && $exception === null) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: "Credit limit exceeded: open exposure {$openExposure} ETB + new invoice {$newAmount} ETB = {$projectedExposure} ETB exceeds limit {$creditLimit} ETB.",
                openExposure: (string) $openExposure,
                creditLimit: (string) $creditLimit,
                overdueCount: $overdueCount,
            );
        }

        // Consume single-use exception when it was needed to allow this invoice
        $neededException = $overdueCount > 0 || $customer->credit_blocked_at !== null || $projectedExposure->isGreaterThan($creditLimit);
        if ($neededException && $exception !== null && $exception->single_use) {
            $exception->forceFill([
                'consumed_at' => $now,
                'status' => CreditException::STATUS_CONSUMED,
            ])->save();
        }

        return new CreditCheckResultDTO(
            allowed: true,
            reason: null,
            openExposure: (string) $openExposure,
            creditLimit: (string) $creditLimit,
            overdueCount: $overdueCount,
        );
    }
}
