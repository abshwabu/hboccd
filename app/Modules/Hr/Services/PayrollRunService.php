<?php

namespace App\Modules\Hr\Services;

use App\Models\User;
use App\Modules\Hr\Contracts\PayrollRunServiceContract;
use App\Modules\Hr\Events\PayrollPosted;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShortageRecovery;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\Payslip;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

class PayrollRunService implements PayrollRunServiceContract
{
    public function __construct(
        private readonly PayrollCalculator $calculator,
    ) {}

    public function approveShortageRecovery(HrShortageRecovery $recovery, User $approver): HrShortageRecovery
    {
        if ($recovery->status !== HrShortageRecovery::STATUS_PENDING) {
            throw new DomainException("Only pending shortage recoveries can be approved (current status: {$recovery->status}).");
        }

        $recovery->forceFill([
            'status' => HrShortageRecovery::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $recovery->refresh();
    }

    public function calculateRun(int $branchId, string $period, string $payDate, User $proposer): PayrollRun
    {
        return DB::transaction(function () use ($branchId, $period, $payDate, $proposer): PayrollRun {
            $runNo = "PAY-{$branchId}-{$period}";

            /** @var PayrollRun $run */
            $run = PayrollRun::withoutGlobalScopes()->updateOrCreate(
                ['branch_id' => $branchId, 'period' => $period],
                [
                    'run_no' => $runNo,
                    'pay_date' => $payDate,
                    'status' => PayrollRun::STATUS_DRAFT,
                    'proposed_by' => $proposer->id,
                ],
            );

            // Load effective-dated tax bands & pension rates (none hard-coded)
            $taxBands = DB::table('income_tax_bands')
                ->where('effective_from', '<=', $payDate)
                ->where(static function ($q) use ($payDate): void {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $payDate);
                })
                ->orderBy('from_amount')
                ->get(['from_amount', 'to_amount', 'rate_pct', 'deduction'])
                ->map(static fn (object $b): array => [
                    'from_amount' => (string) $b->from_amount,
                    'to_amount' => $b->to_amount !== null ? (string) $b->to_amount : null,
                    'rate_pct' => (string) $b->rate_pct,
                    'deduction' => (string) $b->deduction,
                ])->all();

            $pension = DB::table('pension_rates')
                ->where('effective_from', '<=', $payDate)
                ->where(static function ($q) use ($payDate): void {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $payDate);
                })
                ->orderByDesc('effective_from')
                ->first(['employee_pct', 'employer_pct']);

            $empPct = $pension !== null ? (string) $pension->employee_pct : '0.00';
            $erPct = $pension !== null ? (string) $pension->employer_pct : '0.00';

            $employees = Employee::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->whereIn('status', [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE])
                ->get();

            $exceptions = [];
            $totGross = BigDecimal::of('0.00');
            $totTax = BigDecimal::of('0.00');
            $totPenEmp = BigDecimal::of('0.00');
            $totPenEr = BigDecimal::of('0.00');
            $totLoans = BigDecimal::of('0.00');
            $totShortages = BigDecimal::of('0.00');
            $totNet = BigDecimal::of('0.00');

            foreach ($employees as $emp) {
                /** @var Employee $emp */
                $structure = DB::table('salary_structures')
                    ->where('branch_id', $branchId)
                    ->where('employee_id', $emp->id)
                    ->where('effective_from', '<=', $payDate)
                    ->where(static function ($q) use ($payDate): void {
                        $q->whereNull('effective_to')->orWhere('effective_to', '>=', $payDate);
                    })
                    ->orderByDesc('effective_from')
                    ->first(['basic', 'components']);

                $basic = $structure !== null ? (string) $structure->basic : $emp->base_salary;

                $earnings = [];
                if ($structure !== null && $structure->components !== null) {
                    $decoded = json_decode((string) $structure->components, true);
                    if (is_array($decoded)) {
                        $earnings = $decoded;
                    }
                }

                // Active loan deduction
                $loanRow = DB::table('loans_advances')
                    ->where('branch_id', $branchId)
                    ->where('employee_id', $emp->id)
                    ->where('status', 'active')
                    ->where('balance', '>', 0)
                    ->first(['monthly_deduction', 'balance']);

                $loanDed = '0.00';
                if ($loanRow !== null) {
                    $bal = Rounding::money((string) $loanRow->balance);
                    $mth = Rounding::money((string) $loanRow->monthly_deduction);
                    $loanDed = (string) ($mth->isGreaterThan($bal) ? $bal : $mth);
                }

                // Only APPROVED shortage recoveries are deducted
                $approvedShortage = Rounding::money((string) (HrShortageRecovery::withoutGlobalScopes()
                    ->where('branch_id', $branchId)
                    ->where('employee_id', $emp->id)
                    ->where('status', HrShortageRecovery::STATUS_APPROVED)
                    ->sum('amount') ?: '0'));

                // Missing attendance check
                $hasAttendance = DB::table('attendance_records')
                    ->where('employee_id', $emp->id)
                    ->where('date', 'like', "{$period}-%")
                    ->exists();
                if (! $hasAttendance) {
                    $exceptions[] = ['type' => 'missing_attendance', 'employee_id' => $emp->id, 'employee_no' => $emp->employee_no];
                }

                $calc = $this->calculator->calculate(
                    basic: $basic,
                    earnings: $earnings,
                    overtimePay: '0.00',
                    taxBands: $taxBands,
                    employeePensionPct: $empPct,
                    employerPensionPct: $erPct,
                    loanDeduction: $loanDed,
                    approvedShortageDeduction: (string) $approvedShortage,
                );

                if (BigDecimal::of($calc['net'])->isNegative()) {
                    $exceptions[] = ['type' => 'negative_net', 'employee_id' => $emp->id, 'employee_no' => $emp->employee_no, 'net' => $calc['net']];
                }

                Payslip::withoutGlobalScopes()->updateOrCreate(
                    ['payroll_run_id' => $run->id, 'employee_id' => $emp->id],
                    [
                        'branch_id' => $branchId,
                        'lines' => $calc['lines'],
                        'gross' => $calc['gross'],
                        'taxable' => $calc['taxable'],
                        'income_tax' => $calc['income_tax'],
                        'pension_employee' => $calc['pension_employee'],
                        'pension_employer' => $calc['pension_employer'],
                        'loans_deducted' => $calc['loans_deducted'],
                        'shortages_deducted' => $calc['shortages_deducted'],
                        'other_deductions' => $calc['other_deductions'],
                        'net' => $calc['net'],
                    ],
                );

                $totGross = $totGross->plus($calc['gross']);
                $totTax = $totTax->plus($calc['income_tax']);
                $totPenEmp = $totPenEmp->plus($calc['pension_employee']);
                $totPenEr = $totPenEr->plus($calc['pension_employer']);
                $totLoans = $totLoans->plus($calc['loans_deducted']);
                $totShortages = $totShortages->plus($calc['shortages_deducted']);
                $totNet = $totNet->plus($calc['net']);
            }

            $run->forceFill([
                'status' => PayrollRun::STATUS_CALCULATED,
                'exceptions' => $exceptions,
                'totals' => [
                    'gross' => (string) Rounding::money($totGross),
                    'income_tax' => (string) Rounding::money($totTax),
                    'pension_employee' => (string) Rounding::money($totPenEmp),
                    'pension_employer' => (string) Rounding::money($totPenEr),
                    'loans_deducted' => (string) Rounding::money($totLoans),
                    'shortages_deducted' => (string) Rounding::money($totShortages),
                    'net' => (string) Rounding::money($totNet),
                ],
            ])->save();

            return $run->refresh()->load('payslips');
        });
    }

    public function approveRun(PayrollRun $run, User $approver): PayrollRun
    {
        if ($run->status !== PayrollRun::STATUS_CALCULATED) {
            throw new DomainException("Payroll run {$run->run_no} must be calculated before approval.");
        }

        if ($run->proposed_by === $approver->id) {
            throw new DomainException('Separation of duties violation: the proposer of a payroll run cannot approve it.');
        }

        $run->forceFill([
            'status' => PayrollRun::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $run->refresh();
    }

    public function postRun(PayrollRun $run, User $actor): PayrollRun
    {
        if ($run->status !== PayrollRun::STATUS_APPROVED) {
            throw new DomainException("Payroll run {$run->run_no} must be approved before posting.");
        }

        return DB::transaction(function () use ($run, $actor): PayrollRun {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $run->loadMissing('payslips');

            foreach ($run->payslips as $slip) {
                /** @var Payslip $slip */
                if (BigDecimal::of($slip->loans_deducted)->compareTo(BigDecimal::zero()) > 0) {
                    $loan = DB::table('loans_advances')
                        ->where('branch_id', $run->branch_id)
                        ->where('employee_id', $slip->employee_id)
                        ->where('status', 'active')
                        ->first(['id', 'balance']);
                    if ($loan !== null) {
                        $nextBal = Rounding::money(BigDecimal::of((string) $loan->balance)->minus($slip->loans_deducted));
                        if ($nextBal->isNegative()) {
                            $nextBal = BigDecimal::of('0.00');
                        }
                        DB::table('loans_advances')->where('id', $loan->id)->update([
                            'balance' => (string) $nextBal,
                            'status' => $nextBal->isZero() ? 'settled' : 'active',
                            'updated_at' => $now,
                        ]);
                    }
                }

                if (BigDecimal::of($slip->shortages_deducted)->compareTo(BigDecimal::zero()) > 0) {
                    HrShortageRecovery::withoutGlobalScopes()
                        ->where('branch_id', $run->branch_id)
                        ->where('employee_id', $slip->employee_id)
                        ->where('status', HrShortageRecovery::STATUS_APPROVED)
                        ->update([
                            'status' => HrShortageRecovery::STATUS_DEDUCTED,
                            'deducted_in_payroll_run_id' => $run->id,
                            'updated_at' => $now,
                        ]);
                }
            }

            $run->forceFill([
                'status' => PayrollRun::STATUS_POSTED,
                'posted_at' => $now,
            ])->save();

            PayrollPosted::dispatch(
                $run->branch_id,
                $run->id,
                $run->run_no,
                $run->period,
                $run->pay_date->toDateString(),
                $run->totals ?? [],
                $actor->id,
            );

            return $run->refresh();
        });
    }
}
