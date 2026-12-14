<?php

namespace App\Modules\Sales\DTOs;

final readonly class PickListResultDTO
{
    public function __construct(
        public string $pickListRef,
        public string $status, // pending | verified
        public bool $instantDispatch,
    ) {}
}
