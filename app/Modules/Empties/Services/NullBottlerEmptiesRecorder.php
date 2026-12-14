<?php

namespace App\Modules\Empties\Services;

use App\Models\User;
use App\Modules\Empties\Contracts\BottlerEmptiesRecorder;
use App\Modules\Empties\DTOs\BottlerEmptiesBalanceDTO;
use App\Modules\Empties\DTOs\BottlerEmptiesMovementDTO;

/**
 * Documented default implementation of BottlerEmptiesRecorder shipped before Module 08 (Empties).
 * Computes the exact net balance owed/due per returnable type without writing to the empties ledger.
 */
class NullBottlerEmptiesRecorder implements BottlerEmptiesRecorder
{
    public function record(BottlerEmptiesMovementDTO $movement, User $user): BottlerEmptiesBalanceDTO
    {
        return $this->summarize($movement->emptiesReceived, $movement->emptiesReturned);
    }

    public function summarize(array $emptiesReceived, array $emptiesReturned): BottlerEmptiesBalanceDTO
    {
        $receivedByType = [];
        $returnedByType = [];
        $types = [];

        foreach ($emptiesReceived as $item) {
            $type = (string) $item['type'];
            $qty = max(0, (int) $item['qty']);
            $receivedByType[$type] = ($receivedByType[$type] ?? 0) + $qty;
            $types[$type] = true;
        }

        foreach ($emptiesReturned as $item) {
            $type = (string) $item['type'];
            $qty = max(0, (int) $item['qty']);
            $returnedByType[$type] = ($returnedByType[$type] ?? 0) + $qty;
            $types[$type] = true;
        }

        $netByType = [];
        foreach (array_keys($types) as $type) {
            $netByType[$type] = ($receivedByType[$type] ?? 0) - ($returnedByType[$type] ?? 0);
        }

        $totalReceived = array_sum($receivedByType);
        $totalReturned = array_sum($returnedByType);

        return new BottlerEmptiesBalanceDTO(
            receivedByType: $receivedByType,
            returnedByType: $returnedByType,
            netBalanceByType: $netByType,
            totalReceived: $totalReceived,
            totalReturned: $totalReturned,
            netBalance: $totalReceived - $totalReturned,
        );
    }
}
