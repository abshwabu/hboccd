<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

interface AuditLoggerContract
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>  $meta
     */
    public function record(
        string $action,
        Model $auditable,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?User $actor = null,
        array $meta = [],
    ): AuditLog;
}
