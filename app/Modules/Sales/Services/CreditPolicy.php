<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Contracts\CreditPolicyContract;
use App\Modules\Sales\DTOs\CreditCheckResultDTO;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class CreditPolicy implements CreditPolicyContract
{
    public function check(
        int $branchId,
        ?int $customerId,
        string $amount,
        ?CarbonInterface $asOf = null,
    ): CreditCheckResultDTO {
        $today = $asOf !== null
            ? CarbonImmutable::instance($asOf)->setTimezone('Africa/Addis_Ababa')->startOfDay()
            : CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();

        if ($customerId === null) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: 'Walk-in customers are not eligible for credit.',
                openExposure: '0.00',
                creditLimit: '0.00',
                overdueCount: 0,
            );
        }

        $customer = DB::table('customers')
            ->where('id', $customerId)
            ->where('branch_id', $branchId)
            ->first(['id', 'status', 'credit_limit', 'terms_days', 'credit_blocked_at']);

        if ($customer === null) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: 'Customer account not found in this branch.',
                openExposure: '0.00',
                creditLimit: '0.00',
                overdueCount: 0,
            );
        }

        if ((string) $customer->status !== 'active') {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: "Customer status is [{$customer->status}]; pending, closed, or blocked customers cannot receive credit.",
                openExposure: '0.00',
                creditLimit: (string) Rounding::money((string) ($customer->credit_limit ?? '0')),
                overdueCount: 0,
            );
        }

        if ($customer->credit_blocked_at !== null) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: 'Customer account is currently credit-blocked.',
                openExposure: '0.00',
                creditLimit: (string) Rounding::money((string) ($customer->credit_limit ?? '0')),
                overdueCount: 0,
            );
        }

        $creditLimit = Rounding::money((string) ($customer->credit_limit ?? '0'));
        $termsDays = max(0, (int) ($customer->terms_days ?? 0));

        // Calculate open exposure across posted non-void invoices for this customer in this branch
        $invoices = DB::table('sales_invoices')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->get(['id', 'net_due', 'due_date', 'posted_at']);

        $openExposure = BigDecimal::of('0.00');
        $overdueCount = 0;

        foreach ($invoices as $inv) {
            $netDue = BigDecimal::of((string) $inv->net_due);
            $paid = BigDecimal::of((string) (DB::table('payment_allocations as pa')
                ->join('payments as p', 'p.id', '=', 'pa.payment_id')
                ->where('pa.invoice_id', $inv->id)
                ->where('p.status', Payment::STATUS_CONFIRMED)
                ->where('p.method', '!=', Payment::METHOD_CREDIT)
                ->sum('pa.amount') ?: '0'));

            $outstanding = $netDue->minus($paid);
            if ($outstanding->isPositive()) {
                $openExposure = $openExposure->plus($outstanding);

                $dueDate = $inv->due_date !== null
                    ? CarbonImmutable::parse((string) $inv->due_date, 'Africa/Addis_Ababa')->startOfDay()
                    : ($inv->posted_at !== null
                        ? CarbonImmutable::parse((string) $inv->posted_at, 'Africa/Addis_Ababa')->addDays($termsDays)->startOfDay()
                        : $today);

                if ($today->isAfter($dueDate)) {
                    $overdueCount++;
                }
            }
        }

        $openExposureRounded = Rounding::money($openExposure);

        if ($overdueCount > 0) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: "Customer has {$overdueCount} overdue invoice(s) past payment terms ({$termsDays} days).",
                openExposure: (string) $openExposureRounded,
                creditLimit: (string) $creditLimit,
                overdueCount: $overdueCount,
            );
        }

        $requested = Rounding::money($amount);
        $projected = $openExposureRounded->plus($requested);

        if ($projected->isGreaterThan($creditLimit)) {
            return new CreditCheckResultDTO(
                allowed: false,
                reason: "Requested amount ({$requested} ETB) plus open exposure ({$openExposureRounded} ETB) exceeds credit limit ({$creditLimit} ETB).",
                openExposure: (string) $openExposureRounded,
                creditLimit: (string) $creditLimit,
                overdueCount: 0,
            );
        }

        return new CreditCheckResultDTO(
            allowed: true,
            reason: null,
            openExposure: (string) $openExposureRounded,
            creditLimit: (string) $creditLimit,
            overdueCount: 0,
        );
    }
}
