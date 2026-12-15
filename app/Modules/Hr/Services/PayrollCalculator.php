<?php

namespace App\Modules\Hr\Services;

use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Pure, deterministic payroll calculation engine (zero floats, half-up rounding to 2 decimals per line).
 * All tax bands and pension rates are supplied from effective-dated DB tables (none hard-coded).
 */
class PayrollCalculator
{
    /**
     * @param  list<array{code: string, name: string, amount: string, taxable: bool, pensionable: bool}>  $earnings
     * @param  list<array{from_amount: string, to_amount: ?string, rate_pct: string, deduction: string}>  $taxBands
     * @param  list<array{code: string, name: string, amount: string}>  $otherDeductions
     * @return array{
     *     gross: string,
     *     taxable: string,
     *     pensionable: string,
     *     income_tax: string,
     *     pension_employee: string,
     *     pension_employer: string,
     *     loans_deducted: string,
     *     shortages_deducted: string,
     *     other_deductions: string,
     *     net: string,
     *     lines: list<array{code: string, name: string, kind: string, amount: string}>,
     * }
     */
    public function calculate(
        string $basic,
        array $earnings,
        string $overtimePay,
        array $taxBands,
        string $employeePensionPct,
        string $employerPensionPct,
        string $loanDeduction = '0.00',
        string $approvedShortageDeduction = '0.00',
        array $otherDeductions = [],
    ): array {
        $basicDec = Rounding::money($basic);
        $otDec = Rounding::money($overtimePay);

        $gross = $basicDec->plus($otDec);
        $taxable = $basicDec->plus($otDec);
        $pensionable = $basicDec;

        $lines = [
            ['code' => 'BASIC', 'name' => 'Basic Salary', 'kind' => 'earning', 'amount' => (string) $basicDec],
        ];

        if ($otDec->compareTo(BigDecimal::zero()) > 0) {
            $lines[] = ['code' => 'OT', 'name' => 'Overtime Pay', 'kind' => 'earning', 'amount' => (string) $otDec];
        }

        foreach ($earnings as $e) {
            $amt = Rounding::money($e['amount']);
            $gross = $gross->plus($amt);
            if ($e['taxable']) {
                $taxable = $taxable->plus($amt);
            }
            if ($e['pensionable']) {
                $pensionable = $pensionable->plus($amt);
            }
            $lines[] = ['code' => $e['code'], 'name' => $e['name'], 'kind' => 'earning', 'amount' => (string) $amt];
        }

        $gross = Rounding::money($gross);
        $taxable = Rounding::money($taxable);
        $pensionable = Rounding::money($pensionable);

        // Progressive income tax from configurable bands
        $incomeTax = BigDecimal::of('0.00');
        foreach ($taxBands as $band) {
            $from = Rounding::money($band['from_amount']);
            $to = $band['to_amount'] !== null ? Rounding::money($band['to_amount']) : null;

            $geFrom = $taxable->compareTo($from) >= 0;
            $leTo = $to === null || $taxable->compareTo($to) <= 0;

            if ($geFrom && $leTo) {
                $rate = BigDecimal::of($band['rate_pct']);
                $ded = Rounding::money($band['deduction']);
                $computed = $taxable->multipliedBy($rate)->dividedBy(100, 4, RoundingMode::HalfUp)->minus($ded);
                $incomeTax = $computed->isNegative() ? BigDecimal::of('0.00') : Rounding::money($computed);
                break;
            }
        }

        $pensionEmployee = Rounding::money($pensionable->multipliedBy(BigDecimal::of($employeePensionPct))->dividedBy(100, 4, RoundingMode::HalfUp));
        $pensionEmployer = Rounding::money($pensionable->multipliedBy(BigDecimal::of($employerPensionPct))->dividedBy(100, 4, RoundingMode::HalfUp));
        $loanDec = Rounding::money($loanDeduction);
        $shortageDec = Rounding::money($approvedShortageDeduction);

        $otherTotal = BigDecimal::of('0.00');
        foreach ($otherDeductions as $d) {
            $amt = Rounding::money($d['amount']);
            $otherTotal = $otherTotal->plus($amt);
            $lines[] = ['code' => $d['code'], 'name' => $d['name'], 'kind' => 'deduction', 'amount' => (string) $amt];
        }
        $otherTotal = Rounding::money($otherTotal);

        if ($incomeTax->compareTo(BigDecimal::zero()) > 0) {
            $lines[] = ['code' => 'INCOME_TAX', 'name' => 'Income Tax', 'kind' => 'deduction', 'amount' => (string) $incomeTax];
        }
        if ($pensionEmployee->compareTo(BigDecimal::zero()) > 0) {
            $lines[] = ['code' => 'PENSION_EMP', 'name' => 'Employee Pension', 'kind' => 'deduction', 'amount' => (string) $pensionEmployee];
        }
        if ($loanDec->compareTo(BigDecimal::zero()) > 0) {
            $lines[] = ['code' => 'LOAN', 'name' => 'Loan / Advance Deduction', 'kind' => 'deduction', 'amount' => (string) $loanDec];
        }
        if ($shortageDec->compareTo(BigDecimal::zero()) > 0) {
            $lines[] = ['code' => 'SHORTAGE', 'name' => 'Approved Van Shortage Recovery', 'kind' => 'deduction', 'amount' => (string) $shortageDec];
        }

        $net = Rounding::money(
            $gross
                ->minus($incomeTax)
                ->minus($pensionEmployee)
                ->minus($loanDec)
                ->minus($shortageDec)
                ->minus($otherTotal),
        );

        return [
            'gross' => (string) $gross,
            'taxable' => (string) $taxable,
            'pensionable' => (string) $pensionable,
            'income_tax' => (string) $incomeTax,
            'pension_employee' => (string) $pensionEmployee,
            'pension_employer' => (string) $pensionEmployer,
            'loans_deducted' => (string) $loanDec,
            'shortages_deducted' => (string) $shortageDec,
            'other_deductions' => (string) $otherTotal,
            'net' => (string) $net,
            'lines' => $lines,
        ];
    }
}
