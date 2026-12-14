<?php

namespace App\Modules\Sales\DTOs;

final readonly class CreditCheckResultDTO
{
    public function __construct(
        public bool $allowed,
        public ?string $reason,
        public string $openExposure,
        public string $creditLimit,
        public int $overdueCount,
    ) {}
}
