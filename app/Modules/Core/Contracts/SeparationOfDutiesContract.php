<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use App\Modules\Core\Exceptions\SodViolation;
use App\Modules\Core\Models\DocumentAction;
use Illuminate\Database\Eloquent\Model;

interface SeparationOfDutiesContract
{
    /**
     * @param  array<string, mixed>  $context
     *
     * @throws SodViolation
     */
    public function assert(User $user, string $actionKey, string $chainKey, array $context = []): void;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        User $user,
        string $actionKey,
        string $chainKey,
        Model $document,
        array $metadata = [],
    ): DocumentAction;

    /**
     * @param  array<string, mixed>  $context
     *
     * @throws SodViolation
     */
    public function assertAndRecord(
        User $user,
        string $actionKey,
        string $chainKey,
        Model $document,
        array $context = [],
    ): DocumentAction;
}
