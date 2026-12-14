<?php

namespace App\Modules\Sales\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Sales\Contracts\DayClosingServiceContract;
use App\Modules\Sales\Events\DayClosed;
use App\Modules\Sales\Models\DayClosing;
use App\Modules\Sales\Models\Payment;
use App\Support\Rounding;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DayClosingService implements DayClosingServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
        private readonly ChecklistServiceContract $checklists,
    ) {}

    public function closeDay(
        int $branchId,
        CarbonInterface|string $businessDate,
        string $countedCash,
        string $confirmedBank,
        array $checklistAnswers,
        User $cashier,
        User $supervisor,
        ?string $notes = null,
    ): DayClosing {
        if (! $this->access->can($cashier, 'finance.receipts.view', $branchId)
            && ! $this->access->can($cashier, 'sales.invoices.view', $branchId)) {
            throw new AuthorizationException('You do not have permission to initiate day closing.');
        }

        if (! $this->access->can($supervisor, 'sales.orders.approve', $branchId)
            && ! $this->access->can($supervisor, 'finance.receipts.post', $branchId)) {
            throw new AuthorizationException('Supervisor does not have permission to co-sign day closing.');
        }

        if ($cashier->id === $supervisor->id) {
            throw new DomainException('SoD Rule 7: The cashier cannot close the day alone; a different supervisor must co-sign.');
        }

        $date = $businessDate instanceof CarbonInterface
            ? CarbonImmutable::instance($businessDate)->setTimezone('Africa/Addis_Ababa')->toDateString()
            : CarbonImmutable::parse($businessDate, 'Africa/Addis_Ababa')->toDateString();

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($branchId, $date, $countedCash, $confirmedBank, $checklistAnswers, $cashier, $supervisor, $notes, $now): DayClosing {
            $expectedCash = Rounding::money((string) (Payment::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('method', Payment::METHOD_CASH)
                ->where('status', Payment::STATUS_CONFIRMED)
                ->whereDate('created_at', $date)
                ->sum('amount') ?: '0'));

            $expectedBank = Rounding::money((string) (Payment::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('method', Payment::METHOD_BANK)
                ->where('status', Payment::STATUS_CONFIRMED)
                ->whereDate('created_at', $date)
                ->sum('amount') ?: '0'));

            $countedCashDec = Rounding::money($countedCash);
            $confirmedBankDec = Rounding::money($confirmedBank);

            $cashVariance = Rounding::money($countedCashDec->minus($expectedCash));
            $bankVariance = Rounding::money($confirmedBankDec->minus($expectedBank));

            /** @var DayClosing $closing */
            $closing = DayClosing::withoutGlobalScopes()->updateOrCreate(
                [
                    'branch_id' => $branchId,
                    'business_date' => $date,
                ],
                [
                    'expected_cash' => (string) $expectedCash,
                    'counted_cash' => (string) $countedCashDec,
                    'cash_variance' => (string) $cashVariance,
                    'expected_bank' => (string) $expectedBank,
                    'confirmed_bank' => (string) $confirmedBankDec,
                    'bank_variance' => (string) $bankVariance,
                    'status' => DayClosing::STATUS_SUBMITTED,
                    'cashier_id' => $cashier->id,
                    'supervisor_id' => $supervisor->id,
                    'notes' => $notes,
                ],
            );

            // Record mandatory day_closing checklist run
            $checklistStatus = $this->checklists->recordRun('day_closing', $closing, $branchId, $checklistAnswers, $cashier);
            if (! $checklistStatus->isComplete) {
                throw new DomainException('All mandatory day closing checklist items must be ticked before closing the day.');
            }

            // SoD Rule 7: cashier initiates, supervisor verifies
            $chainKey = "day_close:{$branchId}:{$date}";
            $this->sod->assertAndRecord($cashier, SodActions::DAY_CLOSE_INITIATE, $chainKey, $closing);
            $this->sod->assertAndRecord($supervisor, SodActions::DAY_CLOSE_VERIFY, $chainKey, $closing);

            $closing->forceFill([
                'checklist_run_id' => $checklistStatus->runId,
                'status' => DayClosing::STATUS_CLOSED,
                'closed_at' => $now,
            ])->save();

            DayClosed::dispatch(
                $branchId,
                $closing->id,
                $date,
                (string) $expectedCash,
                (string) $countedCashDec,
                (string) $expectedBank,
                (string) $confirmedBankDec,
                $cashier->id,
                $supervisor->id,
            );

            return $closing->refresh();
        });
    }
}
