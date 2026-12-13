<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\DeviationLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Static facade-style entrypoint (`Deviations::require(...)`, `Deviations::request(...)`, `Deviations::approve(...)`).
 */
final class Deviations
{
    public static function request(string $process, string $reason, Model $document, ?User $requestedBy = null): DeviationLog
    {
        return app(DeviationService::class)->request($process, $reason, $document, $requestedBy);
    }

    public static function approve(DeviationLog $deviation, User $approver): DeviationLog
    {
        return app(DeviationService::class)->approve($deviation, $approver);
    }

    public static function reject(DeviationLog $deviation, User $approver): DeviationLog
    {
        return app(DeviationService::class)->reject($deviation, $approver);
    }

    public static function require(string $process, Model $document): DeviationLog
    {
        return app(DeviationService::class)->require($process, $document);
    }
}
