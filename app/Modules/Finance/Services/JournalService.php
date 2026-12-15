<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\FiscalPeriod;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalLine;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class JournalService implements JournalServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
    ) {}

    public function post(
        int $branchId,
        CarbonInterface|string $date,
        array $lines,
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?string $memo = null,
        ?User $actor = null,
    ): Journal {
        if ($lines === []) {
            throw new DomainException('Journal must contain at least two lines.');
        }

        $entryDate = $date instanceof CarbonInterface
            ? CarbonImmutable::instance($date)->startOfDay()
            : CarbonImmutable::parse($date, 'Africa/Addis_Ababa')->startOfDay();

        // Check fiscal period locking
        /** @var FiscalPeriod|null $period */
        $period = FiscalPeriod::query()
            ->where('start_date', '<=', $entryDate->toDateString())
            ->where('end_date', '>=', $entryDate->toDateString())
            ->first();

        if ($period !== null && $period->status !== FiscalPeriod::STATUS_OPEN) {
            throw new DomainException("Cannot post journal on {$entryDate->toDateString()}: fiscal period [{$period->name}] is {$period->status}.");
        }

        $normalized = [];
        $totalDebit = BigDecimal::of('0.00');
        $totalCredit = BigDecimal::of('0.00');

        foreach ($lines as $idx => $line) {
            $accountId = isset($line['account_id'])
                ? (int) $line['account_id']
                : $this->accountIdByCode((string) ($line['account_code'] ?? ''));

            /** @var Account|null $account */
            $account = Account::query()->find($accountId);
            if ($account === null || ! $account->is_active || ! $account->is_postable) {
                throw new DomainException("Account #{$accountId} on line {$idx} is not an active postable account.");
            }

            $debit = Rounding::money((string) ($line['debit'] ?? '0.00'));
            $credit = Rounding::money((string) ($line['credit'] ?? '0.00'));

            if ($debit->isNegative() || $credit->isNegative()) {
                throw new DomainException("Journal line {$idx} cannot have negative debit or credit.");
            }
            if ($debit->isZero() && $credit->isZero()) {
                throw new DomainException("Journal line {$idx} must have a positive debit or credit.");
            }
            if (! $debit->isZero() && ! $credit->isZero()) {
                throw new DomainException("Journal line {$idx} cannot have both debit and credit.");
            }

            $totalDebit = $totalDebit->plus($debit);
            $totalCredit = $totalCredit->plus($credit);

            $normalized[] = [
                'account_id' => $account->id,
                'cost_centre_id' => isset($line['cost_centre_id']) ? (int) $line['cost_centre_id'] : null,
                'debit' => (string) $debit,
                'credit' => (string) $credit,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => isset($line['party_id']) ? (int) $line['party_id'] : null,
                'memo' => $line['memo'] ?? null,
            ];
        }

        $totalDebit = Rounding::money($totalDebit);
        $totalCredit = Rounding::money($totalCredit);

        if ($totalDebit->compareTo($totalCredit) !== 0 || $totalDebit->compareTo(BigDecimal::zero()) <= 0) {
            throw new DomainException("Journal is unbalanced: total debits ({$totalDebit} ETB) must equal total credits ({$totalCredit} ETB) and be > 0.");
        }

        return DB::transaction(function () use ($branchId, $entryDate, $period, $sourceType, $sourceId, $totalDebit, $totalCredit, $memo, $actor, $normalized): Journal {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $journalNo = $this->numbers->next('journal_entry', $branchId);

            /** @var Journal $journal */
            $journal = Journal::withoutGlobalScopes()->create([
                'journal_no' => $journalNo,
                'branch_id' => $branchId,
                'date' => $entryDate->toDateString(),
                'fiscal_period_id' => $period?->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'status' => Journal::STATUS_POSTED,
                'total_debit' => (string) $totalDebit,
                'total_credit' => (string) $totalCredit,
                'memo' => $memo,
                'posted_by' => $actor?->id,
                'posted_at' => $now,
            ]);

            foreach ($normalized as $n) {
                JournalLine::withoutGlobalScopes()->create([
                    'journal_id' => $journal->id,
                    'branch_id' => $branchId,
                    'account_id' => $n['account_id'],
                    'cost_centre_id' => $n['cost_centre_id'],
                    'debit' => $n['debit'],
                    'credit' => $n['credit'],
                    'party_type' => $n['party_type'],
                    'party_id' => $n['party_id'],
                    'memo' => $n['memo'],
                    'created_at' => $now,
                ]);
            }

            return $journal->refresh()->load('lines');
        });
    }

    public function reverse(
        Journal $journal,
        User $actor,
        string $reason,
        CarbonInterface|string|null $reversalDate = null,
    ): Journal {
        $journal->refresh();
        if ($journal->status === Journal::STATUS_REVERSED) {
            throw new DomainException("Journal {$journal->journal_no} has already been reversed.");
        }

        $journal->loadMissing('lines');
        $revDate = $reversalDate ?? CarbonImmutable::now('Africa/Addis_Ababa');

        $reversedLines = [];
        foreach ($journal->lines as $line) {
            /** @var JournalLine $line */
            $reversedLines[] = [
                'account_id' => $line->account_id,
                'cost_centre_id' => $line->cost_centre_id,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'party_type' => $line->party_type,
                'party_id' => $line->party_id,
                'memo' => "Reversal of {$journal->journal_no}: {$reason}",
            ];
        }

        return DB::transaction(function () use ($journal, $revDate, $reversedLines, $reason, $actor): Journal {
            $reversal = $this->post(
                branchId: $journal->branch_id,
                date: $revDate,
                lines: $reversedLines,
                sourceType: 'journal_reversal',
                sourceId: $journal->id,
                memo: "Reversal of {$journal->journal_no}: {$reason}",
                actor: $actor,
            );

            $reversal->forceFill(['reverses_journal_id' => $journal->id])->save();
            $journal->forceFill([
                'status' => Journal::STATUS_REVERSED,
                'reversed_by_journal_id' => $reversal->id,
            ])->save();

            return $reversal->refresh()->load('lines');
        });
    }

    public function closePeriod(FiscalPeriod $period, User $actor): FiscalPeriod
    {
        if (! $this->access->can($actor, 'finance.periods.close')
            && ! $this->access->can($actor, 'finance.journals.post')) {
            throw new AuthorizationException('You do not have permission to close fiscal periods.');
        }

        $period->forceFill(['status' => FiscalPeriod::STATUS_CLOSED])->save();

        return $period->refresh();
    }

    public function lockPeriod(FiscalPeriod $period, User $actor): FiscalPeriod
    {
        if (! $this->access->can($actor, 'finance.periods.close')
            && ! $this->access->can($actor, 'finance.journals.post')) {
            throw new AuthorizationException('You do not have permission to lock fiscal periods.');
        }

        $period->forceFill(['status' => FiscalPeriod::STATUS_LOCKED])->save();

        return $period->refresh();
    }

    public function accountIdByCode(string $code): int
    {
        $id = Account::query()->where('code', $code)->value('id');
        if ($id === null) {
            throw new DomainException("Chart of accounts code [{$code}] not found.");
        }

        return (int) $id;
    }
}
