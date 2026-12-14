<?php

namespace App\Modules\Empties\Contracts;

use App\Models\User;
use App\Modules\Empties\DTOs\BottlerEmptiesBalanceDTO;
use App\Modules\Empties\DTOs\BottlerEmptiesMovementDTO;

interface BottlerEmptiesRecorder
{
    /**
     * Record returnables received with a bottler delivery and empties sent back to the bottler.
     * Module 08 replaces the default NullBottlerEmptiesRecorder with the append-only empties ledger writer.
     */
    public function record(BottlerEmptiesMovementDTO $movement, User $user): BottlerEmptiesBalanceDTO;

    /**
     * Pure summary calculation of received vs returned returnables (balance owed or due).
     *
     * @param  list<array{type: string, product_id?: int|null, qty: int}>  $emptiesReceived
     * @param  list<array{type: string, product_id?: int|null, qty: int}>  $emptiesReturned
     */
    public function summarize(array $emptiesReceived, array $emptiesReturned): BottlerEmptiesBalanceDTO;
}
