<?php

namespace App\Modules\Core\Services;

/**
 * Static facade-style entrypoint (`DocumentNumber::next(type, branchId)`).
 */
final class DocumentNumber
{
    public static function next(string $type, ?int $branchId = null): string
    {
        return app(DocumentNumberService::class)->next($type, $branchId);
    }
}
