<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\DocumentAction;
use Illuminate\Database\Eloquent\Model;

/**
 * Static facade-style entrypoint (`SeparationOfDuties::assert(user, actionKey, chainKey)`).
 */
final class SeparationOfDuties
{
    /**
     * @param  array<string, mixed>  $context
     */
    public static function assert(User $user, string $actionKey, string $chainKey, array $context = []): void
    {
        app(SeparationOfDutiesService::class)->assert($user, $actionKey, $chainKey, $context);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        User $user,
        string $actionKey,
        string $chainKey,
        Model $document,
        array $metadata = [],
    ): DocumentAction {
        return app(SeparationOfDutiesService::class)->record($user, $actionKey, $chainKey, $document, $metadata);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function assertAndRecord(
        User $user,
        string $actionKey,
        string $chainKey,
        Model $document,
        array $context = [],
    ): DocumentAction {
        return app(SeparationOfDutiesService::class)->assertAndRecord($user, $actionKey, $chainKey, $document, $context);
    }
}
