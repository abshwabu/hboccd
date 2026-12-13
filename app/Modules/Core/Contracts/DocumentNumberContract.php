<?php

namespace App\Modules\Core\Contracts;

interface DocumentNumberContract
{
    public function next(string $type, ?int $branchId = null): string;
}
