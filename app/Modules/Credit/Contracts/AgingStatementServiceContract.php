<?php

namespace App\Modules\Credit\Contracts;

use Carbon\CarbonInterface;

interface AgingStatementServiceContract
{
    /**
     * Compute receivables aging buckets (current, 1_30, 31_60, 61_90, over_90) by branch and customer,
     * with drill-down to individual open invoices.
     *
     * @return array{
     *     branch_id: int,
     *     as_of: string,
     *     totals: array{current: string, d1_30: string, d31_60: string, d61_90: string, over_90: string, total: string},
     *     customers: list<array{
     *         customer_id: int,
     *         code: string,
     *         name: string,
     *         terms_days: int,
     *         current: string,
     *         d1_30: string,
     *         d31_60: string,
     *         d61_90: string,
     *         over_90: string,
     *         total: string,
     *         invoices: list<array{invoice_id: int, invoice_no: string, posted_at: string, due_date: string, days_overdue: int, bucket: string, net_due: string, outstanding: string}>,
     *     }>,
     * }
     */
    public function aging(int $branchId, ?int $customerId = null, ?CarbonInterface $asOf = null): array;

    /**
     * Build a full customer statement including invoices, receipts, cheques, and empties balance (cases + ETB).
     *
     * @return array{
     *     branch_id: int,
     *     customer: array{id: int, code: string, name: string, credit_limit: string, terms_days: int, credit_blocked_at: ?string},
     *     from_date: string,
     *     to_date: string,
     *     invoices: list<array{invoice_id: int, invoice_no: string, date: string, net_due: string, outstanding: string}>,
     *     receipts: list<array{payment_id: int, payment_no: string, date: string, method: string, amount: string, status: string}>,
     *     cheques: list<array{cheque_id: int, cheque_no: string, bank: string, amount: string, due_date: string, status: string}>,
     *     total_outstanding_etb: string,
     *     empties_balance: array{total_cases: int, total_value_etb: string, cases: list<array<string, mixed>>},
     * }
     */
    public function statement(
        int $branchId,
        int $customerId,
        CarbonInterface $from,
        CarbonInterface $to,
    ): array;

    /**
     * Dispatch scheduled overdue reminders to credit officers and optionally email/SMS customers.
     *
     * @return array{overdue_customers: int, officer_notifications: int, customer_emails: int, sms_attempted: int}
     */
    public function sendOverdueReminders(
        ?int $branchId = null,
        ?CarbonInterface $asOf = null,
        bool $notifyCustomers = false,
    ): array;
}
