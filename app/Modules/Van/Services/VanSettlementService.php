<?php

namespace App\Modules\Van\Services;

use App\Models\User;
use App\Modules\Catalog\Contracts\DepositResolverContract;
use App\Modules\Catalog\Contracts\PriceResolverContract;
use App\Modules\Catalog\DTOs\ResolvedPriceDTO;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Van\Contracts\VanSettlementServiceContract;
use App\Modules\Van\Events\CreditSaleDeclared;
use App\Modules\Van\Events\ShortageRecoveryRequested;
use App\Modules\Van\Events\TripSettled;
use App\Modules\Van\Models\CreditSaleDeclaration;
use App\Modules\Van\Models\ShortageRecovery;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripBankDeposit;
use App\Modules\Van\Models\TripEmptiesLine;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripLoadLine;
use App\Modules\Van\Models\TripSettlement;
use App\Modules\Warehouse\Contracts\InvestigationServiceContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class VanSettlementService implements VanSettlementServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly SeparationOfDutiesContract $sod,
        private readonly PriceResolverContract $prices,
        private readonly DepositResolverContract $deposits,
        private readonly EmptiesLedgerServiceContract $emptiesLedger,
        private readonly EmptiesServiceContract $empties,
        private readonly DepotSalesServiceContract $sales,
        private readonly InvestigationServiceContract $investigations,
    ) {}

    public function recordReturnCounts(
        Trip $trip,
        array $fullGoodsCounts,
        array $emptiesCounts,
        User $storekeeper,
    ): Trip {
        return DB::transaction(function () use ($trip, $fullGoodsCounts, $emptiesCounts): Trip {
            foreach ($fullGoodsCounts as $fg) {
                $loadLine = TripLoadLine::query()
                    ->where('trip_id', $trip->id)
                    ->where('product_id', (int) $fg['product_id'])
                    ->first();

                if ($loadLine !== null) {
                    $loadLine->forceFill(['counted_on_return_units' => max(0, (int) $fg['counted_units'])])->save();
                }
            }

            foreach ($emptiesCounts as $emp) {
                TripEmptiesLine::query()->updateOrCreate(
                    [
                        'trip_id' => $trip->id,
                        'returnable_item_id' => (int) $emp['returnable_item_id'],
                        'condition' => (string) $emp['condition'],
                    ],
                    [
                        'counted_qty' => max(0, (int) $emp['counted_qty']),
                    ],
                );
            }

            $trip->forceFill(['status' => Trip::STATUS_COUNTED])->save();

            return $trip->refresh()->load(['loadLines', 'emptiesLines']);
        });
    }

    public function declareCreditSale(Trip $trip, array $data, User $cashier): CreditSaleDeclaration
    {
        if (! $this->access->can($cashier, 'van.settlements.create', $trip->branch_id)
            && ! $this->access->can($cashier, 'finance.receipts.create', $trip->branch_id)) {
            throw new AuthorizationException('You do not have permission to declare van credit sales.');
        }

        $customerId = (int) $data['customer_id'];
        $lines = $data['lines'];
        $emptiesReturned = $data['empties_returned_by_customer'] ?? [];
        $date = $trip->trip_date;

        return DB::transaction(function () use ($trip, $data, $cashier, $customerId, $lines, $emptiesReturned, $date): CreditSaleDeclaration {
            $goodsPreVat = BigDecimal::of('0.00');
            $vatTotal = BigDecimal::of('0.00');
            $goodsInclVat = BigDecimal::of('0.00');
            $depositTotal = BigDecimal::of('0.00');

            foreach ($lines as $line) {
                $productId = (int) $line['product_id'];
                $qtyCases = max(0, (int) $line['qty_cases']);
                if ($qtyCases === 0) {
                    continue;
                }

                $resolved = $this->resolveVanPrice($productId, $qtyCases, $date);
                $linePreVat = Rounding::money($resolved->pricePreVat->multipliedBy($qtyCases));
                $lineVat = Rounding::money($resolved->vat->multipliedBy($qtyCases));
                $lineIncl = Rounding::money($resolved->priceInclVat->multipliedBy($qtyCases));

                $goodsPreVat = $goodsPreVat->plus($linePreVat);
                $vatTotal = $vatTotal->plus($lineVat);
                $goodsInclVat = $goodsInclVat->plus($lineIncl);

                $dep = $this->deposits->forCaseByProductId($productId, $date);
                $depositTotal = $depositTotal->plus(Rounding::money($dep->grossTotal->multipliedBy($qtyCases)));
            }

            // Credit good empties returned by this customer (updates customer empties balance)
            $emptiesCreditEtb = $emptiesReturned !== []
                ? $this->empties->creditReturn(
                    branchId: $trip->branch_id,
                    customerId: $customerId,
                    countedLines: $emptiesReturned,
                    document: $trip,
                    documentNo: $trip->trip_no,
                    user: $cashier,
                )
                : '0.00';

            // Issue returnables for cases sold to this credit customer (increases customer empties balance)
            $this->empties->issueWithSale(
                branchId: $trip->branch_id,
                customerId: $customerId,
                productLines: $lines,
                document: $trip,
                documentNo: $trip->trip_no,
                user: $cashier,
            );

            $goodsInclRounded = Rounding::money($goodsInclVat);
            $depositRounded = Rounding::money($depositTotal);
            $emptiesCreditRounded = Rounding::money($emptiesCreditEtb);
            $netAmount = Rounding::money($goodsInclRounded->plus($depositRounded)->minus($emptiesCreditRounded));

            // Create posted van_credit invoice in Module 09 via contract
            $invResult = $this->sales->createVanCreditInvoice([
                'branch_id' => $trip->branch_id,
                'customer_id' => $customerId,
                'goods_pre_vat' => (string) Rounding::money($goodsPreVat),
                'vat_total' => (string) Rounding::money($vatTotal),
                'goods_incl_vat' => (string) $goodsInclRounded,
                'deposit_total' => (string) $depositRounded,
                'empties_credit_total' => (string) $emptiesCreditRounded,
                'net_due' => (string) $netAmount,
                'supporting_invoice_no' => $data['supporting_invoice_no'] ?? null,
                'notes' => "Van credit sale declaration from trip {$trip->trip_no}",
            ], $cashier);

            /** @var CreditSaleDeclaration $decl */
            $decl = CreditSaleDeclaration::withoutGlobalScopes()->create([
                'branch_id' => $trip->branch_id,
                'trip_id' => $trip->id,
                'customer_id' => $customerId,
                'lines' => $lines,
                'goods_value' => (string) $goodsInclRounded,
                'deposit_value' => (string) $depositRounded,
                'empties_credit_value' => (string) $emptiesCreditRounded,
                'net_amount' => (string) $netAmount,
                'empties_returned_by_customer' => $emptiesReturned,
                'supporting_invoice_no' => $data['supporting_invoice_no'] ?? null,
                'sales_invoice_id' => $invResult['invoice_id'],
                'status' => CreditSaleDeclaration::STATUS_INVOICED,
            ]);

            CreditSaleDeclared::dispatch(
                $trip->branch_id,
                $trip->id,
                $decl->id,
                $customerId,
                $decl->goods_value,
                $decl->deposit_value,
                $decl->empties_credit_value,
                $decl->net_amount,
                $decl->sales_invoice_id,
                $cashier->id,
            );

            return $decl->refresh();
        });
    }

    public function calculateExpected(Trip $trip, string $collectionsOfOldDebts = '0.00'): array
    {
        $trip->loadMissing(['loadLines', 'emptiesLines', 'creditDeclarations', 'expenses']);
        $date = $trip->trip_date;

        $products = DB::table('products')
            ->whereIn('id', $trip->loadLines->pluck('product_id')->all())
            ->get(['id', 'code', 'units_per_case', 'is_returnable'])
            ->keyBy('id');

        $salesValue = BigDecimal::of('0.00');
        $depositOnSold = BigDecimal::of('0.00');
        $soldReturnableCases = BigDecimal::of('0.00');
        $soldBySku = [];

        foreach ($trip->loadLines as $line) {
            /** @var TripLoadLine $line */
            $product = $products->get($line->product_id);
            $upc = $product !== null ? max(1, (int) $product->units_per_case) : 24;
            $isReturnable = $product !== null && (bool) $product->is_returnable;

            $soldUnits = $line->derivedSoldUnits();
            $stockVarianceUnits = $soldUnits < 0 ? $soldUnits : 0;
            $effectiveSoldUnits = max(0, $soldUnits);
            $soldCases = BigDecimal::of((string) $effectiveSoldUnits)->dividedBy($upc, 6, RoundingMode::HalfUp);

            $resolved = $this->resolveVanPrice($line->product_id, max(1, intdiv($effectiveSoldUnits, $upc)), $date);
            $lineSales = Rounding::money($resolved->priceInclVat->multipliedBy($soldCases));
            $salesValue = $salesValue->plus($lineSales);

            $lineDeposit = BigDecimal::of('0.00');
            if ($isReturnable && $effectiveSoldUnits > 0) {
                $dep = $this->deposits->forCaseByProductId($line->product_id, $date);
                $lineDeposit = Rounding::money($dep->grossTotal->multipliedBy($soldCases));
                $depositOnSold = $depositOnSold->plus($lineDeposit);
                $soldReturnableCases = $soldReturnableCases->plus($soldCases);
            }

            $soldBySku[] = [
                'product_id' => $line->product_id,
                'product_code' => $product !== null ? (string) $product->code : "SKU-{$line->product_id}",
                'opening_units' => $line->opening_units,
                'topup_units' => $line->topup_units,
                'midday_return_units' => $line->midday_return_units,
                'breakage_units' => $line->breakage_units,
                'counted_on_return_units' => $line->counted_on_return_units ?? 0,
                'sold_units' => $soldUnits,
                'van_price_incl_vat' => (string) $resolved->priceInclVat,
                'line_sales_value' => (string) $lineSales,
                'line_deposit_value' => (string) $lineDeposit,
                'stock_variance_units' => $stockVarianceUnits,
            ];
        }

        // Empties credit at settlement (good + damaged per damaged_empties_credit_mode; foreign & broken = 0)
        $damagedMode = (string) ($this->settings->get('damaged_empties_credit_mode', $trip->branch_id) ?? 'none');
        $damagedMultiplier = match ($damagedMode) {
            'full' => BigDecimal::of('1.00'),
            'partial' => BigDecimal::of('0.50'),
            default => BigDecimal::of('0.00'),
        };

        $emptiesCredit = BigDecimal::of('0.00');
        $countedGoodCrates = 0;

        $itemTypes = DB::table('returnable_items')->pluck('type', 'id')->all();

        foreach ($trip->emptiesLines as $el) {
            /** @var TripEmptiesLine $el */
            $counted = max(0, (int) ($el->counted_qty ?? 0));
            if ($counted === 0) {
                continue;
            }

            $dep = BigDecimal::of($this->emptiesLedger->currentDeposit($el->returnable_item_id, $date));
            if ($el->condition === TripEmptiesLine::CONDITION_GOOD) {
                $emptiesCredit = $emptiesCredit->plus(Rounding::money($dep->multipliedBy($counted)));
                if (($itemTypes[$el->returnable_item_id] ?? '') === 'crate') {
                    $countedGoodCrates += $counted;
                }
            } elseif ($el->condition === TripEmptiesLine::CONDITION_DAMAGED) {
                $emptiesCredit = $emptiesCredit->plus(Rounding::money($dep->multipliedBy($counted)->multipliedBy($damagedMultiplier)));
            }
            // foreign and broken carry 0.00 credit
        }

        // Declared credit net amounts & cases owed by declared credit customers
        $declaredCreditNet = BigDecimal::of('0.00');
        $creditCasesOwed = 0;

        foreach ($trip->creditDeclarations as $decl) {
            /** @var CreditSaleDeclaration $decl */
            if ($decl->status === CreditSaleDeclaration::STATUS_REJECTED) {
                continue;
            }
            $declaredCreditNet = $declaredCreditNet->plus(BigDecimal::of($decl->net_amount));

            $soldCasesDecl = 0;
            foreach ($decl->lines as $dl) {
                $soldCasesDecl += max(0, (int) ($dl['qty_cases'] ?? 0));
            }
            $returnedCasesDecl = 0;
            foreach ($decl->empties_returned_by_customer ?? [] as $ret) {
                if (isset($ret['product_id'])) {
                    $returnedCasesDecl += max(0, (int) ($ret['qty_good'] ?? 0));
                }
            }
            $creditCasesOwed += max(0, $soldCasesDecl - $returnedCasesDecl);
        }

        // Approved expenses: within_cap = true OR approved_by != null
        $approvedExpenses = BigDecimal::of('0.00');
        foreach ($trip->expenses as $exp) {
            /** @var TripExpense $exp */
            if ($exp->within_cap || $exp->approved_by !== null) {
                $approvedExpenses = $approvedExpenses->plus(BigDecimal::of($exp->amount));
            }
        }

        $collectionsDec = Rounding::money($collectionsOfOldDebts);
        $salesRounded = Rounding::money($salesValue);
        $depositRounded = Rounding::money($depositOnSold);
        $emptiesCreditRounded = Rounding::money($emptiesCredit);
        $declaredCreditRounded = Rounding::money($declaredCreditNet);
        $expensesRounded = Rounding::money($approvedExpenses);

        // Expected cash = sales value + deposit on sold - empties credit - declared credit net + collections - approved expenses
        $expectedCash = Rounding::money(
            $salesRounded
                ->plus($depositRounded)
                ->minus($emptiesCreditRounded)
                ->minus($declaredCreditRounded)
                ->plus($collectionsDec)
                ->minus($expensesRounded),
        );

        $expectedBank = Rounding::money((string) (TripBankDeposit::withoutGlobalScopes()
            ->where('trip_id', $trip->id)
            ->sum('amount') ?: '0'));

        // Informational empties variance
        $ratioRaw = $this->settings->get('empties_expected_ratio', $trip->branch_id);
        $ratio = is_numeric($ratioRaw) ? BigDecimal::of((string) $ratioRaw) : BigDecimal::of('1.0');
        $expectedEmptiesCases = Rounding::money(
            $soldReturnableCases->multipliedBy($ratio)->minus($creditCasesOwed),
        );
        $emptiesVarianceCases = Rounding::money(
            BigDecimal::of((string) $countedGoodCrates)->minus($expectedEmptiesCases),
        );

        return [
            'sold_by_sku' => $soldBySku,
            'sales_value' => (string) $salesRounded,
            'deposit_on_sold' => (string) $depositRounded,
            'empties_credit' => (string) $emptiesCreditRounded,
            'declared_credit_net' => (string) $declaredCreditRounded,
            'collections_of_old_debts' => (string) $collectionsDec,
            'approved_expenses' => (string) $expensesRounded,
            'expected_cash' => (string) $expectedCash,
            'expected_bank' => (string) $expectedBank,
            'informational_empties' => [
                'sold_returnable_cases' => (string) Rounding::money($soldReturnableCases),
                'empties_expected_ratio' => (string) $ratio,
                'credit_customer_cases_owed' => $creditCasesOwed,
                'expected_empties_cases' => (string) $expectedEmptiesCases,
                'counted_good_empties_cases' => $countedGoodCrates,
                'empties_variance_cases' => (string) $emptiesVarianceCases,
            ],
        ];
    }

    public function settleAndSign(
        Trip $trip,
        array $settlementData,
        User $salesman,
        User $storekeeper,
        User $cashier,
        ?User $supervisor = null,
    ): TripSettlement {
        if ($trip->status !== Trip::STATUS_COUNTED) {
            throw new DomainException("Trip {$trip->trip_no} must be counted on return before settlement (current status: {$trip->status}).");
        }

        // SoD Rule 8: salesman cannot sign in another role on their own settlement
        if ($salesman->id === $storekeeper->id || $salesman->id === $cashier->id || ($supervisor !== null && $salesman->id === $supervisor->id)) {
            throw new DomainException('SoD Rule 8: The salesman cannot sign as storekeeper, cashier, or supervisor on their own van settlement.');
        }

        $collections = (string) ($settlementData['collections_of_old_debts'] ?? '0.00');
        $expected = $this->calculateExpected($trip, $collections);

        $countedCash = Rounding::money($settlementData['counted_cash']);
        $countedBank = Rounding::money($settlementData['counted_bank']);
        $expectedCash = Rounding::money((string) $expected['expected_cash']);
        $expectedBank = Rounding::money((string) $expected['expected_bank']);

        $cashVariance = Rounding::money($countedCash->minus($expectedCash));
        $bankVariance = Rounding::money($countedBank->minus($expectedBank));

        $cashTolRaw = $this->settings->get('tolerance_van_cash', $trip->branch_id);
        $cashTol = is_numeric($cashTolRaw) ? Rounding::money((string) $cashTolRaw) : BigDecimal::of('0.00');

        $varianceExceedsTolerance = $cashVariance->abs()->isGreaterThan($cashTol)
            || $bankVariance->abs()->isGreaterThan($cashTol);

        if ($varianceExceedsTolerance) {
            if ($supervisor === null) {
                throw new DomainException("Settlement variance (cash: {$cashVariance} ETB, bank: {$bankVariance} ETB) exceeds tolerance ({$cashTol} ETB); supervisor co-sign is required.");
            }
            if (! $this->access->can($supervisor, 'van.settlements.approve', $trip->branch_id)
                && ! $this->access->can($supervisor, 'sales.orders.approve', $trip->branch_id)) {
                throw new AuthorizationException('Supervisor does not have permission to co-sign a van settlement variance.');
            }
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use (
            $trip,
            $settlementData,
            $salesman,
            $storekeeper,
            $cashier,
            $supervisor,
            $expected,
            $countedCash,
            $countedBank,
            $collections,
            $cashVariance,
            $bankVariance,
            $varianceExceedsTolerance,
            $now,
        ): TripSettlement {
            $settlementNo = $this->numbers->next('van_settlement', $trip->branch_id);

            $signoffs = [
                'salesman_id' => $salesman->id,
                'storekeeper_id' => $storekeeper->id,
                'cashier_id' => $cashier->id,
                'supervisor_id' => $supervisor?->id,
                'signed_at' => $now->toIso8601String(),
            ];

            $variances = [
                'cash_variance' => (string) $cashVariance,
                'bank_variance' => (string) $bankVariance,
                'exceeded_tolerance' => $varianceExceedsTolerance,
                'informational_empties' => $expected['informational_empties'],
            ];

            /** @var TripSettlement $settlement */
            $settlement = TripSettlement::withoutGlobalScopes()->create([
                'settlement_no' => $settlementNo,
                'branch_id' => $trip->branch_id,
                'trip_id' => $trip->id,
                'expected_values_snapshot' => $expected,
                'counted_cash' => (string) $countedCash,
                'counted_bank' => (string) $countedBank,
                'collections_of_old_debts' => (string) Rounding::money($collections),
                'variances' => $variances,
                'status' => TripSettlement::STATUS_DRAFT,
                'signoffs' => $signoffs,
                'notes' => $settlementData['notes'] ?? null,
            ]);

            // Record SoD Rule 8 chain
            $chainKey = "van_settlement:{$trip->id}";
            $this->sod->assertAndRecord($salesman, SodActions::SETTLEMENT_SALESMAN_SIGN, $chainKey, $settlement);
            $this->sod->assertAndRecord($storekeeper, SodActions::SETTLEMENT_STOREKEEPER_SIGN, $chainKey, $settlement);
            $this->sod->assertAndRecord($cashier, SodActions::SETTLEMENT_CASHIER_SIGN, $chainKey, $settlement);

            // Credit good empties returned on the van into depot empties_stock
            $goodLines = [];
            foreach ($trip->emptiesLines as $el) {
                if ($el->condition === TripEmptiesLine::CONDITION_GOOD && ($el->counted_qty ?? 0) > 0) {
                    $goodLines[] = [
                        'returnable_item_id' => $el->returnable_item_id,
                        'qty_good' => (int) $el->counted_qty,
                    ];
                }
            }
            if ($goodLines !== []) {
                $this->empties->creditReturn(
                    branchId: $trip->branch_id,
                    customerId: null,
                    countedLines: $goodLines,
                    document: $settlement,
                    documentNo: $settlementNo,
                    user: $storekeeper,
                );
            }

            // Shortage policy -> create shortage_recoveries & dispatch ShortageRecoveryRequested for HR
            if ($varianceExceedsTolerance && $cashVariance->isNegative()) {
                $policy = (string) ($this->settings->get('van_shortage_policy', $trip->branch_id) ?? 'recover_from_salesman');
                $shortageAmount = (string) $cashVariance->abs();

                /** @var ShortageRecovery $recovery */
                $recovery = ShortageRecovery::withoutGlobalScopes()->create([
                    'branch_id' => $trip->branch_id,
                    'trip_id' => $trip->id,
                    'trip_settlement_id' => $settlement->id,
                    'salesman_id' => $trip->salesman_id,
                    'amount' => $shortageAmount,
                    'variance_type' => 'cash',
                    'policy' => $policy,
                    'status' => ShortageRecovery::STATUS_REQUESTED,
                    'notes' => "Cash shortage of {$shortageAmount} ETB on settlement {$settlementNo}",
                ]);

                ShortageRecoveryRequested::dispatch(
                    $trip->branch_id,
                    $recovery->id,
                    $trip->id,
                    $settlement->id,
                    $trip->salesman_id,
                    $recovery->amount,
                    $recovery->variance_type,
                    $recovery->policy,
                );
            }

            // Surpluses are investigated too (Module 07 Investigation)
            if ($varianceExceedsTolerance && $cashVariance->isPositive()) {
                $this->investigations->open(
                    branchId: $trip->branch_id,
                    sourceType: $settlement->getMorphClass(),
                    sourceId: $settlement->id,
                    ownerId: null,
                    ownerRole: 'Operations Manager',
                    dueHours: 24,
                    title: "Van settlement cash surplus ({$settlementNo})",
                    body: "Trip {$trip->trip_no} recorded an unexplained cash surplus of +{$cashVariance} ETB.",
                );
            }

            $settlement->post($cashier);
            $trip->forceFill(['status' => Trip::STATUS_SIGNED])->save();

            TripSettled::dispatch(
                $trip->branch_id,
                $trip->id,
                $trip->trip_no,
                $settlement->id,
                $settlement->settlement_no,
                $trip->salesman_id,
                (string) $expected['sales_value'],
                (string) $expected['deposit_on_sold'],
                (string) $expected['empties_credit'],
                (string) $expected['declared_credit_net'],
                (string) $expected['expected_cash'],
                (string) $countedCash,
                (string) $cashVariance,
                (string) $countedBank,
                (string) $bankVariance,
                $cashier->id,
            );

            return $settlement->refresh();
        });
    }

    private function resolveVanPrice(int $productId, int $qtyCases, CarbonImmutable $date): ResolvedPriceDTO
    {
        try {
            return $this->prices->resolveById($productId, null, $qtyCases, 'van', $date);
        } catch (DomainException) {
            return $this->prices->resolveById($productId, null, $qtyCases, 'standard', $date);
        }
    }
}
