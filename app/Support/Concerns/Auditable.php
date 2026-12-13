<?php

namespace App\Support\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Audit trail contract for domain models.
 *
 * Append-only audit ledger persistence is wired in Module 01 (Core).
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        // Audit observers are attached in Module 01.
    }

    /**
     * Lifecycle events recorded to the audit ledger.
     *
     * @return list<string>
     */
    public function auditableEvents(): array
    {
        return ['created', 'updated', 'approved', 'posted', 'reversed'];
    }

    /**
     * Attributes excluded from audit diff snapshots.
     *
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return ['updated_at'];
    }

    public function shouldAudit(): bool
    {
        return true;
    }
}
