<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Contracts\AutoPostingServiceContract;
use App\Modules\Finance\Contracts\JournalServiceContract;
use App\Modules\Finance\Models\AccountMapping;
use App\Modules\Finance\Models\Journal;
use App\Support\Rounding;
use Brick\Math\BigDecimal;

class AutoPostingService implements AutoPostingServiceContract
{
    public function __construct(
        private readonly JournalServiceContract $journals,
    ) {}

    public function postGoodsReceipt(int $branchId, int $grnId, string $date, string $landedCostExVat, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'goods_receipt', $grnId, function () use ($branchId, $grnId, $date, $landedCostExVat, $memo): Journal {
            [$dr, $cr] = $this->resolveMapping('GoodsReceiptPosted', $branchId, '1200', '2020');

            return $this->journals->post($branchId, $date, [
                ['account_id' => $dr, 'debit' => $landedCostExVat, 'memo' => 'Inventory receipt (landed cost ex VAT)'],
                ['account_id' => $cr, 'credit' => $landedCostExVat, 'memo' => 'GRNI accrual'],
            ], 'goods_receipt', $grnId, $memo !== '' ? $memo : "GRN #{$grnId}");
        });
    }

    public function postSupplierInvoice(int $branchId, int $invoiceId, string $date, string $eExVat, string $fInputVat, string $gTotal, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'supplier_invoice', $invoiceId, function () use ($branchId, $invoiceId, $date, $eExVat, $fInputVat, $gTotal, $memo): Journal {
            $lines = [
                ['account_code' => '2020', 'debit' => $eExVat, 'memo' => 'Clear GRNI (E = A+B+C+D)'],
            ];
            if (BigDecimal::of($fInputVat)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '1300', 'debit' => $fInputVat, 'memo' => 'Input VAT (F)'];
            }
            $lines[] = ['account_code' => '2010', 'credit' => $gTotal, 'memo' => 'Accounts Payable — Bottler (G)'];

            return $this->journals->post($branchId, $date, $lines, 'supplier_invoice', $invoiceId, $memo !== '' ? $memo : "Supplier Invoice #{$invoiceId}");
        });
    }

    public function postSupplierPayment(int $branchId, int $paymentId, string $date, string $gGross, string $payableBank, string $hWithholding, string $bankAccountCode = '1021', string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'supplier_payment', $paymentId, function () use ($branchId, $paymentId, $date, $gGross, $payableBank, $hWithholding, $bankAccountCode, $memo): Journal {
            $lines = [
                ['account_code' => '2010', 'debit' => $gGross, 'memo' => 'Clear AP Bottler (G)'],
                ['account_code' => $bankAccountCode, 'credit' => $payableBank, 'memo' => 'Bank payment (G - H)'],
            ];
            if (BigDecimal::of($hWithholding)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2110', 'credit' => $hWithholding, 'memo' => 'Withholding Tax Payable (H)'];
            }

            return $this->journals->post($branchId, $date, $lines, 'supplier_payment', $paymentId, $memo !== '' ? $memo : "Supplier Payment #{$paymentId}");
        });
    }

    public function postSalesInvoice(
        int $branchId,
        int $invoiceId,
        string $date,
        string $settlementAccountCode,
        string $goodsPreVat,
        string $vatTotal,
        string $depositTotal,
        string $emptiesCreditTotal,
        string $netDue,
        ?int $customerId = null,
        string $memo = '',
    ): Journal {
        return $this->postIdempotent($branchId, 'sales_invoice', $invoiceId, function () use ($branchId, $invoiceId, $date, $settlementAccountCode, $goodsPreVat, $vatTotal, $depositTotal, $emptiesCreditTotal, $netDue, $customerId, $memo): Journal {
            $partyType = $customerId !== null ? 'customer' : null;
            $lines = [];

            if (BigDecimal::of($netDue)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => $settlementAccountCode, 'debit' => $netDue, 'party_type' => $partyType, 'party_id' => $customerId, 'memo' => 'Customer invoice net due'];
            }
            if (BigDecimal::of($emptiesCreditTotal)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2200', 'debit' => $emptiesCreditTotal, 'party_type' => $partyType, 'party_id' => $customerId, 'memo' => 'Empties credit returned'];
            }
            if (BigDecimal::of($goodsPreVat)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '4010', 'credit' => $goodsPreVat, 'memo' => 'Sales — Full Goods'];
            }
            if (BigDecimal::of($vatTotal)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2100', 'credit' => $vatTotal, 'memo' => 'Output VAT (15%)'];
            }
            if (BigDecimal::of($depositTotal)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2200', 'credit' => $depositTotal, 'party_type' => $partyType, 'party_id' => $customerId, 'memo' => 'Customer deposits for empties'];
            }

            return $this->journals->post($branchId, $date, $lines, 'sales_invoice', $invoiceId, $memo !== '' ? $memo : "Sales Invoice #{$invoiceId}");
        });
    }

    public function postSaleReleased(int $branchId, int $releaseId, string $date, string $cogsTotal, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'sale_released', $releaseId, function () use ($branchId, $releaseId, $date, $cogsTotal, $memo): Journal {
            [$dr, $cr] = $this->resolveMapping('SaleReleased', $branchId, '5010', '1200');

            return $this->journals->post($branchId, $date, [
                ['account_id' => $dr, 'debit' => $cogsTotal, 'memo' => 'Cost of Goods Sold'],
                ['account_id' => $cr, 'credit' => $cogsTotal, 'memo' => 'Inventory issue at weighted-average cost'],
            ], 'sale_released', $releaseId, $memo !== '' ? $memo : "Sale Release #{$releaseId}");
        });
    }

    public function postTripSettled(
        int $branchId,
        int $settlementId,
        string $date,
        string $countedCash,
        string $countedBank,
        string $salesPreVat,
        string $vatTotal,
        string $depositOnSold,
        string $emptiesCredit,
        string $declaredCreditNet,
        string $approvedExpenses,
        string $cashVariance,
        string $memo = '',
    ): Journal {
        return $this->postIdempotent($branchId, 'trip_settlement', $settlementId, function () use ($branchId, $settlementId, $date, $countedCash, $countedBank, $salesPreVat, $vatTotal, $depositOnSold, $emptiesCredit, $declaredCreditNet, $approvedExpenses, $cashVariance, $memo): Journal {
            $lines = [];
            $varDec = Rounding::money($cashVariance);

            if (BigDecimal::of($countedCash)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '1010', 'debit' => $countedCash, 'memo' => 'Van settlement counted cash'];
            }
            if (BigDecimal::of($countedBank)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '1021', 'debit' => $countedBank, 'memo' => 'Van settlement bank deposits'];
            }
            if (BigDecimal::of($declaredCreditNet)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '1100', 'debit' => $declaredCreditNet, 'memo' => 'Declared van credit sales'];
            }
            if (BigDecimal::of($emptiesCredit)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2200', 'debit' => $emptiesCredit, 'memo' => 'Empties returned on van'];
            }
            if (BigDecimal::of($approvedExpenses)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '6030', 'debit' => $approvedExpenses, 'memo' => 'Approved van route expenses'];
            }
            if ($varDec->isNegative()) {
                $lines[] = ['account_code' => '1030', 'debit' => (string) $varDec->abs(), 'memo' => 'Van cash shortage receivable'];
            }

            if (BigDecimal::of($salesPreVat)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '4010', 'credit' => $salesPreVat, 'memo' => 'Van sales (ex VAT)'];
            }
            if (BigDecimal::of($vatTotal)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2100', 'credit' => $vatTotal, 'memo' => 'Van sales output VAT'];
            }
            if (BigDecimal::of($depositOnSold)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2200', 'credit' => $depositOnSold, 'memo' => 'Deposit on sold returnables'];
            }
            if ($varDec->isPositive()) {
                $lines[] = ['account_code' => '4020', 'credit' => (string) $varDec, 'memo' => 'Van cash surplus (under investigation)'];
            }

            return $this->journals->post($branchId, $date, $lines, 'trip_settlement', $settlementId, $memo !== '' ? $memo : "Van Settlement #{$settlementId}");
        });
    }

    public function postStockAdjustment(int $branchId, int $adjustmentId, string $date, string $amountEtb, bool $isGain, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'stock_adjustment', $adjustmentId, function () use ($branchId, $adjustmentId, $date, $amountEtb, $isGain, $memo): Journal {
            $lines = $isGain
                ? [
                    ['account_code' => '1200', 'debit' => $amountEtb, 'memo' => 'Inventory gain'],
                    ['account_code' => '4020', 'credit' => $amountEtb, 'memo' => 'Inventory adjustment gain'],
                ]
                : [
                    ['account_code' => '6060', 'debit' => $amountEtb, 'memo' => 'Breakage, spoilage or write-off'],
                    ['account_code' => '1200', 'credit' => $amountEtb, 'memo' => 'Inventory write-down'],
                ];

            return $this->journals->post($branchId, $date, $lines, 'stock_adjustment', $adjustmentId, $memo !== '' ? $memo : "Stock Adjustment #{$adjustmentId}");
        });
    }

    public function postEmptiesRecorded(int $branchId, int $docId, string $date, string $depositValueEtb, bool $isIn, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'empties_recorded', $docId, function () use ($branchId, $docId, $date, $depositValueEtb, $isIn, $memo): Journal {
            $lines = $isIn
                ? [
                    ['account_code' => '1210', 'debit' => $depositValueEtb, 'memo' => 'Empties inventory in at deposit value'],
                    ['account_code' => '2200', 'credit' => $depositValueEtb, 'memo' => 'Customer empties deposit liability'],
                ]
                : [
                    ['account_code' => '2200', 'debit' => $depositValueEtb, 'memo' => 'Empties deposit cleared'],
                    ['account_code' => '1210', 'credit' => $depositValueEtb, 'memo' => 'Empties inventory out at deposit value'],
                ];

            return $this->journals->post($branchId, $date, $lines, 'empties_recorded', $docId, $memo !== '' ? $memo : "Empties #{$docId}");
        });
    }

    public function postExpense(int $branchId, int $expenseId, string $date, string $expenseAccountCode, string $paymentAccountCode, string $amountEtb, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'expense', $expenseId, function () use ($branchId, $expenseId, $date, $expenseAccountCode, $paymentAccountCode, $amountEtb, $memo): Journal {
            return $this->journals->post($branchId, $date, [
                ['account_code' => $expenseAccountCode, 'debit' => $amountEtb, 'memo' => $memo !== '' ? $memo : 'Operating expense'],
                ['account_code' => $paymentAccountCode, 'credit' => $amountEtb, 'memo' => 'Expense settlement'],
            ], 'expense', $expenseId, $memo !== '' ? $memo : "Expense #{$expenseId}");
        });
    }

    public function postPayroll(int $branchId, int $payrollRunId, string $date, string $grossExpense, string $netPayable, string $liabilities, string $memo = ''): Journal
    {
        return $this->postIdempotent($branchId, 'payroll_run', $payrollRunId, function () use ($branchId, $payrollRunId, $date, $grossExpense, $netPayable, $liabilities, $memo): Journal {
            $lines = [
                ['account_code' => '6040', 'debit' => $grossExpense, 'memo' => 'Gross payroll expense'],
                ['account_code' => '1021', 'credit' => $netPayable, 'memo' => 'Net salaries payable'],
            ];
            if (BigDecimal::of($liabilities)->compareTo(BigDecimal::zero()) > 0) {
                $lines[] = ['account_code' => '2300', 'credit' => $liabilities, 'memo' => 'Payroll tax & pension liabilities'];
            }

            return $this->journals->post($branchId, $date, $lines, 'payroll_run', $payrollRunId, $memo !== '' ? $memo : "Payroll Run #{$payrollRunId}");
        });
    }

    /**
     * @param  callable(): Journal  $callback
     */
    private function postIdempotent(int $branchId, string $sourceType, int $sourceId, callable $callback): Journal
    {
        /** @var Journal|null $existing */
        $existing = Journal::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->first();

        if ($existing !== null) {
            return $existing->load('lines');
        }

        return $callback();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveMapping(string $eventKey, int $branchId, string $defaultDebitCode, string $defaultCreditCode): array
    {
        /** @var AccountMapping|null $mapping */
        $mapping = AccountMapping::query()
            ->where('event_key', $eventKey)
            ->where(static function ($q) use ($branchId): void {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            })
            ->orderByRaw('branch_id IS NULL')
            ->first();

        if ($mapping !== null) {
            return [$mapping->debit_account_id, $mapping->credit_account_id];
        }

        return [
            $this->journals->accountIdByCode($defaultDebitCode),
            $this->journals->accountIdByCode($defaultCreditCode),
        ];
    }
}
