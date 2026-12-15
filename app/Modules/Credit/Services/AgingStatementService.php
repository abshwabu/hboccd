<?php

namespace App\Modules\Credit\Services;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Credit\Contracts\AgingStatementServiceContract;
use App\Modules\Credit\Contracts\SmsGatewayContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class AgingStatementService implements AgingStatementServiceContract
{
    public function __construct(
        private readonly EmptiesServiceContract $empties,
        private readonly NotificationServiceContract $notifications,
        private readonly SmsGatewayContract $sms,
    ) {}

    public function aging(int $branchId, ?int $customerId = null, ?CarbonInterface $asOf = null): array
    {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $custQuery = DB::table('customers')
            ->where('branch_id', $branchId)
            ->where('type', 'account')
            ->whereNull('archived_at')
            ->orderBy('name');

        if ($customerId !== null) {
            $custQuery->where('id', $customerId);
        }

        $customers = $custQuery->get(['id', 'code', 'name', 'terms_days']);

        $grand = [
            'current' => BigDecimal::of('0.00'),
            'd1_30' => BigDecimal::of('0.00'),
            'd31_60' => BigDecimal::of('0.00'),
            'd61_90' => BigDecimal::of('0.00'),
            'over_90' => BigDecimal::of('0.00'),
            'total' => BigDecimal::of('0.00'),
        ];

        $customerRows = [];

        foreach ($customers as $c) {
            $cid = (int) $c->id;
            $termsDays = max(0, (int) $c->terms_days);

            $invoices = DB::table('sales_invoices')
                ->where('branch_id', $branchId)
                ->where('customer_id', $cid)
                ->where('status', 'posted')
                ->orderBy('posted_at')
                ->orderBy('id')
                ->get(['id', 'invoice_no', 'net_due', 'posted_at', 'created_at']);

            $buckets = [
                'current' => BigDecimal::of('0.00'),
                'd1_30' => BigDecimal::of('0.00'),
                'd31_60' => BigDecimal::of('0.00'),
                'd61_90' => BigDecimal::of('0.00'),
                'over_90' => BigDecimal::of('0.00'),
                'total' => BigDecimal::of('0.00'),
            ];
            $drilldown = [];

            foreach ($invoices as $inv) {
                $outstanding = $this->invoiceOutstanding((int) $inv->id, (string) $inv->net_due);
                if ($outstanding->compareTo(BigDecimal::zero()) <= 0) {
                    continue;
                }

                $postedAt = CarbonImmutable::parse((string) ($inv->posted_at ?? $inv->created_at));
                $dueDate = $postedAt->addDays($termsDays);
                $daysOverdue = $now->greaterThan($dueDate)
                    ? (int) $dueDate->startOfDay()->diffInDays($now->startOfDay())
                    : 0;

                $bucket = match (true) {
                    $daysOverdue <= 0 => 'current',
                    $daysOverdue <= 30 => 'd1_30',
                    $daysOverdue <= 60 => 'd31_60',
                    $daysOverdue <= 90 => 'd61_90',
                    default => 'over_90',
                };

                $buckets[$bucket] = $buckets[$bucket]->plus($outstanding);
                $buckets['total'] = $buckets['total']->plus($outstanding);

                $drilldown[] = [
                    'invoice_id' => (int) $inv->id,
                    'invoice_no' => (string) $inv->invoice_no,
                    'posted_at' => $postedAt->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'days_overdue' => $daysOverdue,
                    'bucket' => $bucket,
                    'net_due' => (string) Rounding::money((string) $inv->net_due),
                    'outstanding' => (string) $outstanding,
                ];
            }

            if ($buckets['total']->compareTo(BigDecimal::zero()) <= 0 && $customerId === null) {
                continue;
            }

            foreach (array_keys($grand) as $k) {
                $grand[$k] = $grand[$k]->plus($buckets[$k]);
            }

            $customerRows[] = [
                'customer_id' => $cid,
                'code' => (string) $c->code,
                'name' => (string) $c->name,
                'terms_days' => $termsDays,
                'current' => (string) Rounding::money($buckets['current']),
                'd1_30' => (string) Rounding::money($buckets['d1_30']),
                'd31_60' => (string) Rounding::money($buckets['d31_60']),
                'd61_90' => (string) Rounding::money($buckets['d61_90']),
                'over_90' => (string) Rounding::money($buckets['over_90']),
                'total' => (string) Rounding::money($buckets['total']),
                'invoices' => $drilldown,
            ];
        }

        return [
            'branch_id' => $branchId,
            'as_of' => $now->toDateString(),
            'totals' => [
                'current' => (string) Rounding::money($grand['current']),
                'd1_30' => (string) Rounding::money($grand['d1_30']),
                'd31_60' => (string) Rounding::money($grand['d31_60']),
                'd61_90' => (string) Rounding::money($grand['d61_90']),
                'over_90' => (string) Rounding::money($grand['over_90']),
                'total' => (string) Rounding::money($grand['total']),
            ],
            'customers' => $customerRows,
        ];
    }

    public function statement(
        int $branchId,
        int $customerId,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array {
        $customer = DB::table('customers')
            ->where('id', $customerId)
            ->where('branch_id', $branchId)
            ->first(['id', 'code', 'name', 'credit_limit', 'terms_days', 'credit_blocked_at']);

        if ($customer === null) {
            throw new DomainException("Customer #{$customerId} not found in branch #{$branchId}.");
        }

        $fromDate = CarbonImmutable::instance($from)->startOfDay();
        $toDate = CarbonImmutable::instance($to)->endOfDay();

        $invoiceRows = DB::table('sales_invoices')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->where('status', 'posted')
            ->whereBetween('posted_at', [$fromDate, $toDate])
            ->orderBy('posted_at')
            ->get(['id', 'invoice_no', 'net_due', 'posted_at']);

        $totalOutstanding = BigDecimal::of('0.00');
        $invoices = [];
        foreach ($invoiceRows as $inv) {
            $out = $this->invoiceOutstanding((int) $inv->id, (string) $inv->net_due);
            $totalOutstanding = $totalOutstanding->plus($out);
            $invoices[] = [
                'invoice_id' => (int) $inv->id,
                'invoice_no' => (string) $inv->invoice_no,
                'date' => CarbonImmutable::parse((string) $inv->posted_at)->toDateString(),
                'net_due' => (string) Rounding::money((string) $inv->net_due),
                'outstanding' => (string) $out,
            ];
        }

        $receipts = DB::table('payments')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->whereBetween('created_at', [$fromDate, $toDate])
            ->orderBy('created_at')
            ->get(['id', 'payment_no', 'created_at', 'method', 'amount', 'status'])
            ->map(static fn (object $p): array => [
                'payment_id' => (int) $p->id,
                'payment_no' => (string) $p->payment_no,
                'date' => CarbonImmutable::parse((string) $p->created_at)->toDateString(),
                'method' => (string) $p->method,
                'amount' => (string) Rounding::money((string) $p->amount),
                'status' => (string) $p->status,
            ])->values()->all();

        $cheques = DB::table('cheques')
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->whereBetween('received_at', [$fromDate, $toDate])
            ->orderBy('received_at')
            ->get(['id', 'cheque_no', 'bank', 'amount', 'due_date', 'status'])
            ->map(static fn (object $ch): array => [
                'cheque_id' => (int) $ch->id,
                'cheque_no' => (string) $ch->cheque_no,
                'bank' => (string) $ch->bank,
                'amount' => (string) Rounding::money((string) $ch->amount),
                'due_date' => (string) $ch->due_date,
                'status' => (string) $ch->status,
            ])->values()->all();

        $emptiesDto = $this->empties->balance($branchId, $customerId, $toDate);
        $totalCases = array_sum(array_map(static fn (array $c): int => (int) $c['complete_cases'], $emptiesDto->cases));

        return [
            'branch_id' => $branchId,
            'customer' => [
                'id' => (int) $customer->id,
                'code' => (string) $customer->code,
                'name' => (string) $customer->name,
                'credit_limit' => (string) Rounding::money((string) $customer->credit_limit),
                'terms_days' => (int) $customer->terms_days,
                'credit_blocked_at' => $customer->credit_blocked_at !== null ? (string) $customer->credit_blocked_at : null,
            ],
            'from_date' => $fromDate->toDateString(),
            'to_date' => $toDate->toDateString(),
            'invoices' => $invoices,
            'receipts' => $receipts,
            'cheques' => $cheques,
            'total_outstanding_etb' => (string) Rounding::money($totalOutstanding),
            'empties_balance' => [
                'total_cases' => $totalCases,
                'total_value_etb' => $emptiesDto->totalValueEtb,
                'cases' => $emptiesDto->cases,
            ],
        ];
    }

    public function sendOverdueReminders(
        ?int $branchId = null,
        ?CarbonInterface $asOf = null,
        bool $notifyCustomers = false,
    ): array {
        $now = $asOf !== null
            ? CarbonImmutable::instance($asOf)
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $branchIds = $branchId !== null
            ? [$branchId]
            : DB::table('branches')->pluck('id')->map(static fn (mixed $v): int => (int) $v)->all();

        $overdueCustomers = 0;
        $officerNotifications = 0;
        $customerEmails = 0;
        $smsAttempted = 0;

        foreach ($branchIds as $bId) {
            $aging = $this->aging($bId, null, $now);

            foreach ($aging['customers'] as $row) {
                $overdueTotal = BigDecimal::of($row['d1_30'])
                    ->plus($row['d31_60'])
                    ->plus($row['d61_90'])
                    ->plus($row['over_90']);

                if ($overdueTotal->compareTo(BigDecimal::zero()) <= 0) {
                    continue;
                }

                $overdueCustomers++;
                $overdueRounded = (string) Rounding::money($overdueTotal);

                $officerIds = DB::table('role_assignments')
                    ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
                    ->where('roles.name', 'Finance/Accountant')
                    ->where(static function ($q) use ($bId): void {
                        $q->where('role_assignments.branch_id', $bId)
                            ->orWhereNull('role_assignments.branch_id');
                    })
                    ->pluck('role_assignments.user_id')
                    ->all();

                $officers = User::query()->whereIn('id', $officerIds)->get();
                if ($officers->isNotEmpty()) {
                    $this->notifications->notify(
                        recipients: $officers,
                        title: "Overdue credit reminder: {$row['name']} ({$row['code']})",
                        body: "Customer {$row['name']} has {$overdueRounded} ETB overdue as of {$aging['as_of']}.",
                        meta: [
                            'branch_id' => $bId,
                            'customer_id' => $row['customer_id'],
                            'overdue_etb' => $overdueRounded,
                        ],
                    );
                    $officerNotifications += $officers->count();
                }

                if ($notifyCustomers) {
                    $phone = DB::table('customers')->where('id', $row['customer_id'])->value('phone');
                    if (is_string($phone) && trim($phone) !== '') {
                        $this->sms->send(
                            $phone,
                            "Reminder: Your account {$row['code']} has {$overdueRounded} ETB overdue. Please settle promptly.",
                        );
                        $smsAttempted++;
                    }
                    $customerEmails++;
                }
            }
        }

        return [
            'overdue_customers' => $overdueCustomers,
            'officer_notifications' => $officerNotifications,
            'customer_emails' => $customerEmails,
            'sms_attempted' => $smsAttempted,
        ];
    }

    private function invoiceOutstanding(int $invoiceId, string $netDue): BigDecimal
    {
        $directPaid = DB::table('payments')
            ->where('invoice_id', $invoiceId)
            ->whereIn('status', ['confirmed', 'posted'])
            ->sum('amount');

        $allocPaid = DB::table('payment_allocations')
            ->where('invoice_id', $invoiceId)
            ->sum('amount');

        $paid = BigDecimal::of((string) ($directPaid ?: '0'))->plus(BigDecimal::of((string) ($allocPaid ?: '0')));
        $outstanding = Rounding::money(BigDecimal::of($netDue)->minus($paid));

        return $outstanding->compareTo(BigDecimal::zero()) > 0 ? $outstanding : BigDecimal::of('0.00');
    }
}
