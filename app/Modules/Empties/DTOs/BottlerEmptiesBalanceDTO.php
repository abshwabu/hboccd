<?php

namespace App\Modules\Empties\DTOs;

final readonly class BottlerEmptiesBalanceDTO
{
    /**
     * @param  array<string, int>  $receivedByType
     * @param  array<string, int>  $returnedByType
     * @param  array<string, int>  $netBalanceByType  Positive = owed to bottler; negative = due from bottler.
     */
    public function __construct(
        public array $receivedByType,
        public array $returnedByType,
        public array $netBalanceByType,
        public int $totalReceived,
        public int $totalReturned,
        public int $netBalance,
    ) {}

    /**
     * @return array{
     *     received_by_type: array<string, int>,
     *     returned_by_type: array<string, int>,
     *     net_balance_by_type: array<string, int>,
     *     total_received: int,
     *     total_returned: int,
     *     net_balance: int,
     *     direction: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'received_by_type' => $this->receivedByType,
            'returned_by_type' => $this->returnedByType,
            'net_balance_by_type' => $this->netBalanceByType,
            'total_received' => $this->totalReceived,
            'total_returned' => $this->totalReturned,
            'net_balance' => $this->netBalance,
            'direction' => $this->netBalance > 0 ? 'owed_to_bottler' : ($this->netBalance < 0 ? 'due_from_bottler' : 'balanced'),
        ];
    }
}
