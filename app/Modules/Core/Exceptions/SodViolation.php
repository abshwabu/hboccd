<?php

namespace App\Modules\Core\Exceptions;

use DomainException;

class SodViolation extends DomainException
{
    public function __construct(
        string $message,
        public readonly int $ruleNumber,
        public readonly string $actionKey,
        public readonly string $chainKey,
        public readonly ?string $conflictingAction = null,
    ) {
        parent::__construct($message.' A different eligible user must perform this action.');
    }
}
