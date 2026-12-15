<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Contracts\LedgerAndBankingServiceContract;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\FixedAsset;
use App\Modules\Finance\Models\OperatingExpense;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class LedgerAndBankingService implements LedgerAndBankingServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly JournalServiceContract $journals,
        private readonly AutoPostingServiceContract $autoPost,
        private readonly CollectionServiceContract $collections,
    ) {}

    public function payablesSummary(int $branchId): array
    {
        $invoiced = DB::table('supplier_invoices')
            ->where('branch_id', $branchId)
            ->whereIn('status', ['posted', 'matched', 'approved', 'paid'])
            ->sum('grand_total_g');

        $withholding = DB::table('supplier_invoices')
            ->where('branch_id', $branchId)
            ->whereIn('status', ['posted', 'matched', 'approved', 'paid'])
            ->sum('withholding_h');

        $paid = DB::table('supplier_payments')
            ->where('branch_id', $branchId)
            ->where('status', 'paid')
            ->sum('amount');

        $invDec = Rounding::money((string) ($invoiced ?: '0'));
        $whtDec = Rounding::money((string) ($withholding ?: '0'));
        $paidDec = Rounding::money((string) ($paid ?: '0'));
        $open = Rounding::money($invDec->minus($whtDec)->minus($paidDec));
        if ($open->isNegative()) {
            $open = BigDecimal::of('0.00');
        }

        return [
            'total_invoiced' => (string) $invDec,
            'total_withholding' => (string) $whtDec,
            'total_paid' => (string) $paidDec,
            'open_payable' => (string) $open,
        ];
    }

    public function cashbook(int $branchId, ?int $bankAccountId = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        $accountCode = '1010';
        if ($bankAccountId !== null) {
            $mappedCode = Account::query()->where('bank_account_id', $bankAccountId)->value('code');
            $accountCode = is_string($mappedCode) ? $mappedCode : '1021';
        }

        $accountId = $this->journals->accountIdByCode($accountCode);

        $query = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.branch_id', $branchId)
            ->where('journal_lines.account_id', $accountId)
            ->orderBy('journals.date')
            ->orderBy('journal_lines.id');

        if ($fromDate !== null) {
            $query->where('journals.date', '>=', $fromDate);
        }
        if ($toDate !== null) {
            $query->where('journals.date', '<=', $toDate);
        }

        $rows = $query->get(['journals.journal_no', 'journals.date', 'journal_lines.memo', 'journal_lines.debit', 'journal_lines.credit']);

        $running = BigDecimal::of('0.00');
        $entries = [];
        foreach ($rows as $r) {
            $dr = Rounding::money((string) $r->debit);
            $cr = Rounding::money((string) $r->credit);
            $running = Rounding::money($running->plus($dr)->minus($cr));

            $entries[] = [
                'journal_no' => (string) $r->journal_no,
                'date' => (string) $r->date,
                'memo' => $r->memo !== null ? (string) $r->memo : null,
                'debit' => (string) $dr,
                'credit' => (string) $cr,
                'running_balance' => (string) $running,
            ];
        }

        return [
            'account_code' => $accountCode,
            'closing_balance' => (string) $running,
            'entries' => $entries,
        ];
    }

    public function importAndReconcileBankStatement(int $branchId, int $bankAccountId, array $lines, User $actor): array
    {
        return DB::transaction(function () use ($branchId, $bankAccountId, $lines, $actor): array {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $mappedCode = Account::query()->where('bank_account_id', $bankAccountId)->value('code');
            $accountId = $this->journals->accountIdByCode(is_string($mappedCode) ? $mappedCode : '1021');

            $imported = 0;
            $matched = 0;
            $unmatchedTotal = BigDecimal::of('0.00');
            $unmatchedCount = 0;

            foreach ($lines as $line) {
                $amt = Rounding::money($line['amount']);

                /** @var BankStatementLine $stmt */
                $stmt = BankStatementLine::withoutGlobalScopes()->create([
                    'branch_id' => $branchId,
                    'bank_account_id' => $bankAccountId,
                    'statement_date' => $line['statement_date'],
                    'reference' => $line['reference'],
                    'description' => $line['description'] ?? null,
                    'amount' => (string) $amt,
                    'status' => BankStatementLine::STATUS_UNMATCHED,
                ]);
                $imported++;

                // Match against an unlinked journal line on this bank account with matching amount
                $alreadyMatchedIds = BankStatementLine::withoutGlobalScopes()
                    ->whereNotNull('matched_journal_line_id')
                    ->pluck('matched_journal_line_id')
                    ->all();

                $candidateQuery = DB::table('journal_lines')
                    ->where('branch_id', $branchId)
                    ->where('account_id', $accountId);

                if ($alreadyMatchedIds !== []) {
                    $candidateQuery->whereNotIn('id', $alreadyMatchedIds);
                }

                if ($amt->isPositive()) {
                    $candidateQuery->where('debit', (string) $amt);
                } else {
                    $candidateQuery->where('credit', (string) $amt->abs());
                }

                $candidateId = $candidateQuery->value('id');
                if ($candidateId !== null) {
                    $stmt->forceFill([
                        'matched_journal_line_id' => (int) $candidateId,
                        'matched_at' => $now,
                        'matched_by' => $actor->id,
                        'status' => BankStatementLine::STATUS_MATCHED,
                    ])->save();
                    $matched++;
                } else {
                    $unmatchedCount++;
                    $unmatchedTotal = $unmatchedTotal->plus($amt);
                }
            }

            return [
                'imported' => $imported,
                'matched' => $matched,
                'unmatched_count' => $unmatchedCount,
                'unmatched_total_etb' => (string) Rounding::money($unmatchedTotal),
            ];
        });
    }

    public function confirmCustomerBankPayment(int $paymentId, User $financeUser): array
    {
        $payment = DB::table('payments')->where('id', $paymentId)->first();
        if ($payment === null) {
            throw new DomainException("Payment #{$paymentId} not found.");
        }

        // SoD Rule 4: Finance cannot confirm/post a payment they created/received
        if ((int) $payment->received_by === $financeUser->id) {
            throw new DomainException('SoD Rule 4: The user who recorded a bank payment cannot confirm it.');
        }

        $res = $this->collections->confirmBankReceipt($paymentId, $financeUser);

        // Post bank receipt journal (Dr Bank, Cr AR)
        $mappedCode = $payment->bank_account_id !== null
            ? Account::query()->where('bank_account_id', (int) $payment->bank_account_id)->value('code')
            : null;
        $bankCode = is_string($mappedCode) ? $mappedCode : '1021';

        $this->journals->post(
            branchId: (int) $payment->branch_id,
            date: CarbonImmutable::now('Africa/Addis_Ababa')->toDateString(),
            lines: [
                ['account_code' => $bankCode, 'debit' => (string) Rounding::money((string) $payment->amount), 'memo' => "Confirmed bank receipt {$payment->payment_no}"],
                ['account_code' => '1100', 'credit' => (string) Rounding::money((string) $payment->amount), 'party_type' => 'customer', 'party_id' => (int) $payment->customer_id, 'memo' => "Customer receipt {$payment->payment_no}"],
            ],
            sourceType: 'payment_confirmed',
            sourceId: $paymentId,
            memo: "Customer bank payment confirmed ({$payment->payment_no})",
            actor: $financeUser,
        );

        return [
            'payment_id' => $res['payment_id'],
            'status' => $res['status'],
            'allocated_total' => $res['allocated_total'],
        ];
    }

    public function createExpense(
        int $branchId,
        string $category,
        string $amount,
        string $description,
        User $creator,
        string $accountCode = '6070',
        string $paymentMethod = 'petty_cash',
        ?string $receiptAttachment = null,
    ): OperatingExpense {
        $amt = Rounding::money($amount);
        if ($amt->compareTo(BigDecimal::zero()) <= 0) {
            throw new DomainException('Expense amount must be positive.');
        }

        $expenseNo = 'EXP-'.$branchId.'-'.strtoupper(substr(md5(uniqid((string) $creator->id, true)), 0, 8));

        /** @var OperatingExpense $exp */
        $exp = OperatingExpense::withoutGlobalScopes()->create([
            'expense_no' => $expenseNo,
            'branch_id' => $branchId,
            'category' => $category,
            'account_code' => $accountCode,
            'payment_method' => $paymentMethod,
            'amount' => (string) $amt,
            'receipt_attachment' => $receiptAttachment,
            'description' => $description,
            'status' => OperatingExpense::STATUS_DRAFT,
            'created_by' => $creator->id,
        ]);

        return $exp;
    }

    public function approveAndPostExpense(OperatingExpense $expense, User $approver, ?string $postDate = null): OperatingExpense
    {
        if (! $this->access->can($approver, 'finance.journals.post', $expense->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve and post operating expenses.');
        }

        if ($expense->created_by === $approver->id) {
            throw new DomainException('SoD Rule 4: The creator of an expense cannot approve and post it.');
        }

        return DB::transaction(function () use ($expense, $approver, $postDate): OperatingExpense {
            $date = $postDate ?? CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();
            $payCode = $expense->payment_method === 'bank' ? '1021' : '1010';

            $journal = $this->autoPost->postExpense(
                branchId: $expense->branch_id,
                expenseId: $expense->id,
                date: $date,
                expenseAccountCode: $expense->account_code,
                paymentAccountCode: $payCode,
                amountEtb: $expense->amount,
                memo: "Expense {$expense->expense_no}: {$expense->description}",
            );

            $expense->forceFill([
                'status' => OperatingExpense::STATUS_POSTED,
                'approved_by' => $approver->id,
                'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'journal_id' => $journal->id,
            ])->save();

            return $expense->refresh();
        });
    }

    public function verifyFourWayMatchForSupplierPayment(int $branchId, int $supplierInvoiceId, User $approver): array
    {
        $issues = [];
        $inv = DB::table('supplier_invoices')
            ->where('id', $supplierInvoiceId)
            ->where('branch_id', $branchId)
            ->first();

        if ($inv === null) {
            return ['matched' => false, 'issues' => ["Supplier invoice #{$supplierInvoiceId} not found."]];
        }

        // SoD Rule 4: creator cannot approve payment
        if (isset($inv->created_by) && (int) $inv->created_by === $approver->id) {
            $issues[] = 'SoD Rule 4: Finance user who registered the supplier invoice cannot approve its payment.';
        }

        if (empty($inv->purchase_order_id)) {
            $issues[] = 'Missing linked signed Purchase Order.';
        } else {
            $poStatus = DB::table('purchase_orders')->where('id', $inv->purchase_order_id)->value('status');
            if (! in_array($poStatus, ['approved', 'sent', 'partially_received', 'received', 'closed'], true)) {
                $issues[] = "Linked Purchase Order is not approved (status: {$poStatus}).";
            }
        }

        $grn = DB::table('goods_receipts')
            ->where('branch_id', $branchId)
            ->where('purchase_order_id', $inv->purchase_order_id)
            ->where('status', 'posted')
            ->first(['id', 'delivery_note_no']);

        if ($grn === null) {
            $issues[] = 'Missing posted Goods Receipt Note (GRN) for this Purchase Order.';
        } elseif (empty($grn->delivery_note_no)) {
            $issues[] = 'Missing delivery note reference on GRN.';
        }

        return [
            'matched' => $issues === [],
            'issues' => $issues,
        ];
    }

    public function postMonthlyDepreciation(int $branchId, string $date, User $actor): array
    {
        return DB::transaction(function () use ($branchId, $date, $actor): array {
            $assets = FixedAsset::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('status', FixedAsset::STATUS_ACTIVE)
                ->get();

            $totalDep = BigDecimal::of('0.00');
            $count = 0;

            foreach ($assets as $asset) {
                /** @var FixedAsset $asset */
                $depreciable = BigDecimal::of($asset->cost)->minus($asset->salvage_value);
                $remaining = $depreciable->minus($asset->accumulated_depreciation);
                if ($remaining->compareTo(BigDecimal::zero()) <= 0 || $asset->useful_life_months <= 0) {
                    continue;
                }

                $monthly = Rounding::money($depreciable->dividedBy($asset->useful_life_months, 4, RoundingMode::HalfUp));
                $charge = $monthly->isGreaterThan($remaining) ? Rounding::money($remaining) : $monthly;

                if ($charge->compareTo(BigDecimal::zero()) <= 0) {
                    continue;
                }

                $asset->forceFill([
                    'accumulated_depreciation' => (string) Rounding::money(BigDecimal::of($asset->accumulated_depreciation)->plus($charge)),
                ])->save();

                $totalDep = $totalDep->plus($charge);
                $count++;
            }

            $totalRounded = Rounding::money($totalDep);
            $journalId = null;

            if ($totalRounded->compareTo(BigDecimal::zero()) > 0) {
                $journal = $this->journals->post(
                    branchId: $branchId,
                    date: $date,
                    lines: [
                        ['account_code' => '6050', 'debit' => (string) $totalRounded, 'memo' => "Monthly depreciation ({$count} assets)"],
                        ['account_code' => '1590', 'credit' => (string) $totalRounded, 'memo' => 'Accumulated depreciation'],
                    ],
                    sourceType: 'monthly_depreciation',
                    sourceId: null,
                    memo: "Monthly fixed asset depreciation ({$date})",
                    actor: $actor,
                );
                $journalId = $journal->id;
            }

            return [
                'assets_depreciated' => $count,
                'total_depreciation_etb' => (string) $totalRounded,
                'journal_id' => $journalId,
            ];
        });
    }
}
