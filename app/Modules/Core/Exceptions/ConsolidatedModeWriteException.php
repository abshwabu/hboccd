<?php

namespace App\Modules\Core\Exceptions;

use DomainException;

class ConsolidatedModeWriteException extends DomainException
{
    public function __construct(string $message = 'Data is read-only in Consolidated mode. Switch to a specific branch to make changes.')
    {
        parent::__construct($message);
    }
}
