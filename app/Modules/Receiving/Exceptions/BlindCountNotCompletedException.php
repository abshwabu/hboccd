<?php

namespace App\Modules\Receiving\Exceptions;

use DomainException;

class BlindCountNotCompletedException extends DomainException
{
    public function __construct(string $message = 'Blind count must be saved before comparing against delivery note and PO quantities.')
    {
        parent::__construct($message);
    }
}
