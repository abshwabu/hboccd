<?php

namespace App\Modules\Empties\Services;

use App\Models\User;
use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\DTOs\BottlerEmptiesBalanceDTO;
use App\Modules\Empties\DTOs\BottlerEmptiesMovementDTO;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Real implementation of BottlerEmptiesRecorder (replacing NullBottlerEmptiesRecorder).
 * Records returnables received with bottler deliveries (+) and empties sent back (-) into empties_ledger.
 */
class RealBottlerEmptiesRecorder implements BottlerEmptiesRecorder
{
    public function __construct(
        private readonly EmptiesLedgerServiceContract $ledger,
        private readonly NullBottlerEmptiesRecorder $summarizer,
    ) {}

    public function record(BottlerEmptiesMovementDTO $movement, User $user): BottlerEmptiesBalanceDTO
    {
        $summary = $this->summarize($movement->emptiesReceived, $movement->emptiesReturned);
        $postedAt = CarbonImmutable::parse($movement->movementDate, 'Africa/Addis_Ababa');

        if ($movement->supplierId === null) {
            return $summary;
        }

        DB::transaction(function () use ($movement, $user, $postedAt): void {
            // 1. Returnables received WITH delivery increase bottler balance owed (+)
            foreach ($movement->emptiesReceived as $item) {
                $qty = max(0, (int) $item['qty']);
                if ($qty === 0) {
                    continue;
                }

                $this->recordMovementItem($movement, $item, $qty, $user, $postedAt, 'Returnables received with bottler delivery');
            }

            // 2. Empties sent back TO bottler reduce bottler balance owed (-)
            foreach ($movement->emptiesReturned as $item) {
                $qty = max(0, (int) $item['qty']);
                if ($qty === 0) {
                    continue;
                }

                $this->recordMovementItem($movement, $item, -$qty, $user, $postedAt, 'Empties sent back to bottler');
            }
        });

        return $summary;
    }

    public function summarize(array $emptiesReceived, array $emptiesReturned): BottlerEmptiesBalanceDTO
    {
        return $this->summarizer->summarize($emptiesReceived, $emptiesReturned);
    }

    /**
     * @param  array{type: string, product_id: int|null, qty: int}  $item
     */
    private function recordMovementItem(
        BottlerEmptiesMovementDTO $movement,
        array $item,
        int $delta,
        User $user,
        CarbonImmutable $postedAt,
        string $notes,
    ): void {
        if ($item['type'] === 'empty_cases') {
            $productId = $item['product_id']
                ?? (int) (DB::table('products')->where('code', 'EMP-300-CR-24RB')->value('id') ?? 0);

            if ($productId > 0) {
                $this->ledger->recordEmptyCaseSkuMovement(
                    branchId: $movement->branchId,
                    partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
                    partyId: $movement->supplierId,
                    productId: $productId,
                    casesDelta: $delta,
                    condition: EmptiesLedgerEntry::CONDITION_GOOD,
                    documentType: 'goods_receipt',
                    documentId: $movement->grnId,
                    documentNo: $movement->grnNo,
                    user: $user,
                    postedAt: $postedAt,
                    notes: $notes,
                );
            }

            return;
        }

        $returnableType = match ($item['type']) {
            'bottles' => 'bottle',
            'crates' => 'crate',
            'pallets' => 'pallet',
            default => null,
        };

        if ($returnableType === null) {
            return;
        }

        $itemId = (int) (DB::table('returnable_items')->where('type', $returnableType)->value('id') ?? 0);
        if ($itemId > 0) {
            $this->ledger->recordComponentMovement(
                branchId: $movement->branchId,
                partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
                partyId: $movement->supplierId,
                returnableItemId: $itemId,
                qtyDelta: $delta,
                condition: EmptiesLedgerEntry::CONDITION_GOOD,
                documentType: 'goods_receipt',
                documentId: $movement->grnId,
                documentNo: $movement->grnNo,
                user: $user,
                postedAt: $postedAt,
                notes: $notes,
            );
        }
    }
}
