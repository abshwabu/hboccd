<?php

namespace App\Modules\Empties\Services;

use App\Models\User;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\DTOs\EmptiesPartyBalanceDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use App\Modules\Empties\Models\EmptiesStock;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EmptiesLedgerService implements EmptiesLedgerServiceContract
{
    public function recordComponentMovement(
        int $branchId,
        string $partyType,
        ?int $partyId,
        int $returnableItemId,
        int $qtyDelta,
        string $condition,
        string $documentType,
        int $documentId,
        ?string $documentNo = null,
        ?int $locationId = null,
        ?User $user = null,
        ?CarbonInterface $postedAt = null,
        ?string $notes = null,
    ): EmptiesLedgerEntry {
        if (! in_array($partyType, EmptiesLedgerEntry::PARTY_TYPES, true)) {
            throw new InvalidArgumentException("Invalid empties party_type [{$partyType}].");
        }

        if (! in_array($condition, EmptiesLedgerEntry::CONDITIONS, true)) {
            throw new InvalidArgumentException("Invalid empties condition [{$condition}].");
        }

        if ($qtyDelta === 0) {
            throw new InvalidArgumentException('Empties movement qty_delta cannot be zero.');
        }

        $at = $postedAt !== null
            ? CarbonImmutable::instance($postedAt)->setTimezone('Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        // Value delta uses effective deposit in force for good/damaged; foreign/broken carry 0.00 deposit credit
        $deposit = in_array($condition, [EmptiesLedgerEntry::CONDITION_GOOD, EmptiesLedgerEntry::CONDITION_DAMAGED], true)
            ? BigDecimal::of($this->currentDeposit($returnableItemId, $at))
            : BigDecimal::of('0.00');

        $valueDelta = (string) Rounding::money($deposit->multipliedBy($qtyDelta));

        return DB::transaction(function () use (
            $branchId,
            $partyType,
            $partyId,
            $returnableItemId,
            $qtyDelta,
            $condition,
            $valueDelta,
            $documentType,
            $documentId,
            $documentNo,
            $locationId,
            $user,
            $at,
            $notes,
        ): EmptiesLedgerEntry {
            /** @var EmptiesLedgerEntry $entry */
            $entry = EmptiesLedgerEntry::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'party_type' => $partyType,
                'party_id' => $partyId,
                'returnable_item_id' => $returnableItemId,
                'condition' => $condition,
                'qty_delta' => $qtyDelta,
                'value_delta' => $valueDelta,
                'document_type' => $documentType,
                'document_id' => $documentId,
                'document_no' => $documentNo,
                'user_id' => $user?->id,
                'posted_at' => $at,
                'notes' => $notes,
            ]);

            if ($partyType === EmptiesLedgerEntry::PARTY_WAREHOUSE) {
                $this->applyDepotStockDelta($branchId, $returnableItemId, $condition, $locationId, $qtyDelta);
            }

            return $entry;
        }, 5);
    }

    public function recordEmptyCaseSkuMovement(
        int $branchId,
        string $partyType,
        ?int $partyId,
        int $productId,
        int $casesDelta,
        string $condition,
        string $documentType,
        int $documentId,
        ?string $documentNo = null,
        ?int $locationId = null,
        ?User $user = null,
        ?CarbonInterface $postedAt = null,
        ?string $notes = null,
    ): array {
        if ($casesDelta === 0) {
            return [];
        }

        $product = DB::table('products')->where('id', $productId)->first(['id', 'code', 'is_returnable']);
        if ($product === null) {
            throw new InvalidArgumentException("Product #{$productId} not found.");
        }

        // 1. Check if $productId is an empty-case SKU referenced in returnable_links.empty_case_product_id
        $links = DB::table('returnable_links')
            ->where('empty_case_product_id', $productId)
            ->selectRaw('returnable_item_id, MAX(qty_per_case) as qty_per_case')
            ->groupBy('returnable_item_id')
            ->get();

        // 2. Otherwise, if it is a returnable full-goods SKU, expand via returnable_links.product_id
        if ($links->isEmpty() && (bool) $product->is_returnable) {
            $links = DB::table('returnable_links')
                ->where('product_id', $productId)
                ->get(['returnable_item_id', 'qty_per_case']);
        }

        // PET products (not returnable & not linked as an empty-case SKU) NEVER create returnable rows
        if ($links->isEmpty()) {
            return [];
        }

        return DB::transaction(function () use (
            $links,
            $branchId,
            $partyType,
            $partyId,
            $casesDelta,
            $condition,
            $documentType,
            $documentId,
            $documentNo,
            $locationId,
            $user,
            $postedAt,
            $notes,
        ): array {
            $entries = [];

            foreach ($links as $link) {
                $qtyPerCase = (int) $link->qty_per_case;
                $componentDelta = $casesDelta * $qtyPerCase;
                if ($componentDelta === 0) {
                    continue;
                }

                $entries[] = $this->recordComponentMovement(
                    branchId: $branchId,
                    partyType: $partyType,
                    partyId: $partyId,
                    returnableItemId: (int) $link->returnable_item_id,
                    qtyDelta: $componentDelta,
                    condition: $condition,
                    documentType: $documentType,
                    documentId: $documentId,
                    documentNo: $documentNo,
                    locationId: $locationId,
                    user: $user,
                    postedAt: $postedAt,
                    notes: $notes,
                );
            }

            return $entries;
        }, 5);
    }

    public function partyBalance(
        int $branchId,
        string $partyType,
        int $partyId,
        ?CarbonInterface $asOf = null,
    ): EmptiesPartyBalanceDTO {
        $at = $asOf !== null
            ? CarbonImmutable::instance($asOf)->setTimezone('Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $rows = DB::table('empties_ledger')
            ->join('returnable_items', 'returnable_items.id', '=', 'empties_ledger.returnable_item_id')
            ->where('empties_ledger.branch_id', $branchId)
            ->where('empties_ledger.party_type', $partyType)
            ->where('empties_ledger.party_id', $partyId)
            ->where('empties_ledger.posted_at', '<=', $at)
            ->groupBy('empties_ledger.returnable_item_id', 'returnable_items.code', 'returnable_items.name', 'returnable_items.type')
            ->selectRaw('empties_ledger.returnable_item_id, returnable_items.code, returnable_items.name, returnable_items.type, SUM(empties_ledger.qty_delta) as net_qty')
            ->orderBy('returnable_items.type')
            ->orderBy('returnable_items.code')
            ->get();

        $components = [];
        $qtyByItemId = [];
        $codeByItemId = [];
        $totalValue = BigDecimal::of('0.00');

        foreach ($rows as $row) {
            $itemId = (int) $row->returnable_item_id;
            $qty = (int) $row->net_qty;
            $deposit = BigDecimal::of($this->currentDeposit($itemId, $at));
            $value = Rounding::money($deposit->multipliedBy($qty));
            $totalValue = $totalValue->plus($value);

            $qtyByItemId[$itemId] = $qty;
            $codeByItemId[$itemId] = (string) $row->code;

            $components[] = [
                'returnable_item_id' => $itemId,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'qty' => $qty,
                'current_deposit_etb' => (string) Rounding::money($deposit),
                'value_etb' => (string) $value,
            ];
        }

        // Derive case equivalents via returnable_links.empty_case_product_id
        $linkRows = DB::table('returnable_links')
            ->join('products', 'products.id', '=', 'returnable_links.empty_case_product_id')
            ->whereNotNull('returnable_links.empty_case_product_id')
            ->selectRaw('returnable_links.empty_case_product_id, products.code as empty_case_code, returnable_links.returnable_item_id, MAX(returnable_links.qty_per_case) as qty_per_case')
            ->groupBy('returnable_links.empty_case_product_id', 'products.code', 'returnable_links.returnable_item_id')
            ->get();

        $byEmptyCase = [];
        foreach ($linkRows as $lr) {
            $ecId = (int) $lr->empty_case_product_id;
            $byEmptyCase[$ecId]['code'] = (string) $lr->empty_case_code;
            $byEmptyCase[$ecId]['items'][(int) $lr->returnable_item_id] = (int) $lr->qty_per_case;
        }

        $cases = [];
        foreach ($byEmptyCase as $ecId => $spec) {
            $hasAny = false;
            $sign = 1;
            $completeAbs = PHP_INT_MAX;

            foreach ($spec['items'] as $itemId => $perCase) {
                $qty = $qtyByItemId[$itemId] ?? 0;
                if ($qty !== 0) {
                    $hasAny = true;
                    $sign = $qty < 0 ? -1 : 1;
                }
                $completeAbs = min($completeAbs, intdiv(abs($qty), max(1, $perCase)));
            }

            if (! $hasAny) {
                continue;
            }

            $completeCases = $completeAbs === PHP_INT_MAX ? 0 : ($completeAbs * $sign);
            $loose = [];
            foreach ($spec['items'] as $itemId => $perCase) {
                $qty = $qtyByItemId[$itemId] ?? 0;
                $rem = $qty - ($completeCases * $perCase);
                if ($rem !== 0) {
                    $loose[$codeByItemId[$itemId] ?? "item_{$itemId}"] = $rem;
                }
            }

            $cases[] = [
                'empty_case_product_id' => $ecId,
                'empty_case_code' => $spec['code'],
                'complete_cases' => $completeCases,
                'loose_components' => $loose,
            ];
        }

        return new EmptiesPartyBalanceDTO(
            branchId: $branchId,
            partyType: $partyType,
            partyId: $partyId,
            components: $components,
            cases: $cases,
            totalValueEtb: (string) Rounding::money($totalValue),
        );
    }

    public function depotStockSummary(int $branchId, ?CarbonInterface $asOf = null): array
    {
        $rows = DB::table('empties_stock')
            ->join('returnable_items', 'returnable_items.id', '=', 'empties_stock.returnable_item_id')
            ->where('empties_stock.branch_id', $branchId)
            ->orderBy('returnable_items.type')
            ->orderBy('returnable_items.code')
            ->get([
                'empties_stock.returnable_item_id',
                'returnable_items.code',
                'returnable_items.name',
                'returnable_items.type',
                'empties_stock.condition',
                'empties_stock.location_id',
                'empties_stock.qty',
            ]);

        $result = [];
        foreach ($rows as $row) {
            $itemId = (int) $row->returnable_item_id;
            $qty = (int) $row->qty;
            $deposit = BigDecimal::of($this->currentDeposit($itemId, $asOf));
            $value = Rounding::money($deposit->multipliedBy($qty));

            $result[] = [
                'returnable_item_id' => $itemId,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'condition' => (string) $row->condition,
                'location_id' => $row->location_id !== null ? (int) $row->location_id : null,
                'qty' => $qty,
                'current_deposit_etb' => (string) Rounding::money($deposit),
                'value_etb' => (string) $value,
            ];
        }

        return $result;
    }

    public function currentDeposit(int $returnableItemId, ?CarbonInterface $asOf = null): string
    {
        $date = $asOf !== null
            ? CarbonImmutable::instance($asOf)->setTimezone('Africa/Addis_Ababa')->toDateString()
            : CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();

        $amount = DB::table('returnable_deposits')
            ->where('returnable_item_id', $returnableItemId)
            ->where('effective_from', '<=', $date)
            ->where(static function ($q) use ($date): void {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
            })
            ->orderByDesc('effective_from')
            ->value('deposit_amount');

        return is_numeric($amount) ? (string) Rounding::money((string) $amount) : '0.00';
    }

    private function applyDepotStockDelta(
        int $branchId,
        int $returnableItemId,
        string $condition,
        ?int $locationId,
        int $qtyDelta,
    ): void {
        $query = EmptiesStock::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('returnable_item_id', $returnableItemId)
            ->where('condition', $condition);

        if ($locationId === null) {
            $query->whereNull('location_id');
        } else {
            $query->where('location_id', $locationId);
        }

        /** @var EmptiesStock|null $row */
        $row = $query->lockForUpdate()->first();

        $current = $row !== null ? $row->qty : 0;
        $next = $current + $qtyDelta;

        if ($next < 0) {
            throw new DomainException("Insufficient depot empties stock for returnable_item #{$returnableItemId} ({$condition}): have {$current}, delta {$qtyDelta}.");
        }

        if ($row === null) {
            EmptiesStock::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'returnable_item_id' => $returnableItemId,
                'condition' => $condition,
                'location_id' => $locationId,
                'qty' => $next,
            ]);
        } else {
            $row->forceFill(['qty' => $next])->save();
        }
    }
}
