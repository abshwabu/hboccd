<?php

namespace App\Modules\Empties\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AuditLoggerContract;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Empties\DTOs\EmptiesPartyBalanceDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EmptiesService implements EmptiesServiceContract
{
    public function __construct(
        private readonly EmptiesLedgerServiceContract $ledger,
        private readonly AccessServiceContract $access,
        private readonly AuditLoggerContract $audit,
    ) {}

    public function issueWithSale(
        int $branchId,
        ?int $customerId,
        array $productLines,
        Model $document,
        ?string $documentNo = null,
        ?User $user = null,
    ): string {
        $isWalkIn = $this->isWalkInCustomer($customerId);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $totalDeposit = BigDecimal::of('0.00');

        DB::transaction(function () use ($branchId, $customerId, $isWalkIn, $productLines, $document, $documentNo, $user, $now, &$totalDeposit): void {
            foreach ($productLines as $line) {
                $productId = (int) $line['product_id'];
                $qtyCases = max(0, (int) $line['qty_cases']);
                if ($qtyCases === 0) {
                    continue;
                }

                $lineDeposit = $this->calculateCaseDeposit($productId, $qtyCases, $now);
                $totalDeposit = $totalDeposit->plus($lineDeposit);

                // Walk-ins create NO customer empties balance
                if (! $isWalkIn && $customerId !== null && $lineDeposit->isPositive()) {
                    $this->ledger->recordEmptyCaseSkuMovement(
                        branchId: $branchId,
                        partyType: EmptiesLedgerEntry::PARTY_CUSTOMER,
                        partyId: $customerId,
                        productId: $productId,
                        casesDelta: $qtyCases,
                        condition: EmptiesLedgerEntry::CONDITION_GOOD,
                        documentType: $document->getMorphClass(),
                        documentId: (int) $document->getKey(),
                        documentNo: $documentNo,
                        user: $user,
                        postedAt: $now,
                        notes: 'Returnables issued with sale',
                    );
                }
            }
        });

        return (string) Rounding::money($totalDeposit);
    }

    public function creditReturn(
        int $branchId,
        ?int $customerId,
        array $countedLines,
        Model $document,
        ?string $documentNo = null,
        ?User $user = null,
    ): string {
        $isWalkIn = $this->isWalkInCustomer($customerId);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $totalCredit = BigDecimal::of('0.00');

        DB::transaction(function () use ($branchId, $customerId, $isWalkIn, $countedLines, $document, $documentNo, $user, $now, &$totalCredit): void {
            foreach ($countedLines as $line) {
                $qtyGood = max(0, (int) $line['qty_good']);
                if ($qtyGood === 0) {
                    continue;
                }

                $productId = isset($line['product_id']) ? (int) $line['product_id'] : null;
                $itemId = isset($line['returnable_item_id']) ? (int) $line['returnable_item_id'] : null;

                if ($productId !== null) {
                    $credit = $this->calculateCaseDeposit($productId, $qtyGood, $now);
                    if ($credit->isZero()) {
                        continue; // PET product
                    }
                    $totalCredit = $totalCredit->plus($credit);

                    // Increase depot empties stock
                    $this->ledger->recordEmptyCaseSkuMovement(
                        branchId: $branchId,
                        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
                        partyId: null,
                        productId: $productId,
                        casesDelta: $qtyGood,
                        condition: EmptiesLedgerEntry::CONDITION_GOOD,
                        documentType: $document->getMorphClass(),
                        documentId: (int) $document->getKey(),
                        documentNo: $documentNo,
                        user: $user,
                        postedAt: $now,
                        notes: 'Good empties returned',
                    );

                    // Reduce account customer balance
                    if (! $isWalkIn && $customerId !== null) {
                        $this->ledger->recordEmptyCaseSkuMovement(
                            branchId: $branchId,
                            partyType: EmptiesLedgerEntry::PARTY_CUSTOMER,
                            partyId: $customerId,
                            productId: $productId,
                            casesDelta: -$qtyGood,
                            condition: EmptiesLedgerEntry::CONDITION_GOOD,
                            documentType: $document->getMorphClass(),
                            documentId: (int) $document->getKey(),
                            documentNo: $documentNo,
                            user: $user,
                            postedAt: $now,
                            notes: 'Empties return credit',
                        );
                    }
                } elseif ($itemId !== null) {
                    $dep = BigDecimal::of($this->ledger->currentDeposit($itemId, $now));
                    $totalCredit = $totalCredit->plus(Rounding::money($dep->multipliedBy($qtyGood)));

                    $this->ledger->recordComponentMovement(
                        branchId: $branchId,
                        partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
                        partyId: null,
                        returnableItemId: $itemId,
                        qtyDelta: $qtyGood,
                        condition: EmptiesLedgerEntry::CONDITION_GOOD,
                        documentType: $document->getMorphClass(),
                        documentId: (int) $document->getKey(),
                        documentNo: $documentNo,
                        user: $user,
                        postedAt: $now,
                        notes: 'Loose good empties returned',
                    );

                    if (! $isWalkIn && $customerId !== null) {
                        $this->ledger->recordComponentMovement(
                            branchId: $branchId,
                            partyType: EmptiesLedgerEntry::PARTY_CUSTOMER,
                            partyId: $customerId,
                            returnableItemId: $itemId,
                            qtyDelta: -$qtyGood,
                            condition: EmptiesLedgerEntry::CONDITION_GOOD,
                            documentType: $document->getMorphClass(),
                            documentId: (int) $document->getKey(),
                            documentNo: $documentNo,
                            user: $user,
                            postedAt: $now,
                            notes: 'Loose empties return credit',
                        );
                    }
                }
            }
        });

        return (string) Rounding::money($totalCredit);
    }

    public function balance(int $branchId, int $customerId, ?CarbonInterface $asOf = null): EmptiesPartyBalanceDTO
    {
        return $this->ledger->partyBalance($branchId, EmptiesLedgerEntry::PARTY_CUSTOMER, $customerId, $asOf);
    }

    public function settleInCash(
        int $branchId,
        int $customerId,
        int $emptyCaseProductId,
        int $casesToSettle,
        string $direction,
        User $approver,
        ?string $notes = null,
    ): array {
        if (! $this->access->can($approver, 'empties.empties_returns.approve', $branchId)) {
            throw new AuthorizationException('Cash settlement of empties balance requires manager approval.');
        }

        if ($this->isWalkInCustomer($customerId)) {
            throw new DomainException('Walk-in customers have no empties balance to settle in cash.');
        }

        if ($casesToSettle <= 0) {
            throw new InvalidArgumentException('Cases to settle must be positive.');
        }

        if (! in_array($direction, ['charge_customer', 'payout_customer'], true)) {
            throw new InvalidArgumentException("Invalid cash settlement direction [{$direction}]. Use charge_customer or payout_customer.");
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $settlementEtb = (string) Rounding::money($this->calculateCaseDeposit($emptyCaseProductId, $casesToSettle, $now));
        $delta = $direction === 'charge_customer' ? -$casesToSettle : $casesToSettle;

        $entries = $this->ledger->recordEmptyCaseSkuMovement(
            branchId: $branchId,
            partyType: EmptiesLedgerEntry::PARTY_CUSTOMER,
            partyId: $customerId,
            productId: $emptyCaseProductId,
            casesDelta: $delta,
            condition: EmptiesLedgerEntry::CONDITION_GOOD,
            documentType: 'empties_cash_settlement',
            documentId: $customerId,
            documentNo: sprintf('EMP-CASH-%d-%s', $customerId, $now->format('YmdHis')),
            user: $approver,
            postedAt: $now,
            notes: trim("Cash settlement ({$direction}): {$casesToSettle} cases = {$settlementEtb} ETB. ".($notes ?? '')),
        );

        $firstEntry = $entries[0] ?? null;
        if ($firstEntry !== null) {
            $this->audit->record(
                action: 'empties_cash_settlement',
                auditable: $firstEntry,
                oldValues: [],
                newValues: [
                    'customer_id' => $customerId,
                    'cases_settled' => $casesToSettle,
                    'direction' => $direction,
                    'settlement_etb' => $settlementEtb,
                    'approved_by' => $approver->id,
                ],
                actor: $approver,
            );
        }

        return [
            'settlement_etb' => $settlementEtb,
            'cases_settled' => $casesToSettle,
            'direction' => $direction,
            'balance_after' => $this->balance($branchId, $customerId, $now),
        ];
    }

    public function depotCountLines(int $branchId): array
    {
        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $items = DB::table('returnable_items')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'type']);

        $stockByItem = DB::table('empties_stock')
            ->where('branch_id', $branchId)
            ->where('condition', EmptiesLedgerEntry::CONDITION_GOOD)
            ->groupBy('returnable_item_id')
            ->selectRaw('returnable_item_id, SUM(qty) as total_qty')
            ->pluck('total_qty', 'returnable_item_id');

        $lines = [];
        foreach ($items as $item) {
            $itemId = (int) $item->id;
            $lines[] = [
                'returnable_item_id' => $itemId,
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'type' => (string) $item->type,
                'system_qty' => (int) ($stockByItem[$itemId] ?? 0),
                'deposit_etb' => $this->ledger->currentDeposit($itemId, $now),
            ];
        }

        return $lines;
    }

    public function adjustFromCount(
        int $branchId,
        int $returnableItemId,
        int $qtyDelta,
        Model $document,
        ?string $documentNo = null,
        ?User $user = null,
        ?string $notes = null,
    ): void {
        if ($qtyDelta === 0) {
            return;
        }

        $this->ledger->recordComponentMovement(
            branchId: $branchId,
            partyType: EmptiesLedgerEntry::PARTY_WAREHOUSE,
            partyId: null,
            returnableItemId: $returnableItemId,
            qtyDelta: $qtyDelta,
            condition: EmptiesLedgerEntry::CONDITION_GOOD,
            documentType: 'empties_count_adjustment',
            documentId: (int) $document->getKey(),
            documentNo: $documentNo,
            user: $user,
            postedAt: CarbonImmutable::now('Africa/Addis_Ababa'),
            notes: $notes ?? 'Monthly full count empties adjustment',
        );
    }

    private function isWalkInCustomer(?int $customerId): bool
    {
        if ($customerId === null) {
            return true;
        }

        $type = DB::table('customers')->where('id', $customerId)->value('type');

        return $type === null || $type === 'walk_in';
    }

    private function calculateCaseDeposit(int $productId, int $qtyCases, CarbonImmutable $at): BigDecimal
    {
        $links = DB::table('returnable_links')
            ->where('empty_case_product_id', $productId)
            ->selectRaw('returnable_item_id, MAX(qty_per_case) as qty_per_case')
            ->groupBy('returnable_item_id')
            ->get();

        if ($links->isEmpty()) {
            $isReturnable = (bool) (DB::table('products')->where('id', $productId)->value('is_returnable') ?? false);
            if ($isReturnable) {
                $links = DB::table('returnable_links')
                    ->where('product_id', $productId)
                    ->get(['returnable_item_id', 'qty_per_case']);
            }
        }

        if ($links->isEmpty()) {
            return BigDecimal::of('0.00');
        }

        $caseDeposit = BigDecimal::of('0.00');
        foreach ($links as $link) {
            $dep = BigDecimal::of($this->ledger->currentDeposit((int) $link->returnable_item_id, $at));
            $caseDeposit = $caseDeposit->plus($dep->multipliedBy((int) $link->qty_per_case));
        }

        return Rounding::money($caseDeposit->multipliedBy($qtyCases));
    }
}
