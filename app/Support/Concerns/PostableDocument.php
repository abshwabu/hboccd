<?php

namespace App\Support\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Lifecycle and immutability contract for postable ERP documents.
 *
 * Full posting/reversal guards and ledger enforcement are wired in Module 01 (Core).
 *
 * @mixin Model
 */
trait PostableDocument
{
    public static function bootPostableDocument(): void
    {
        // Immutability guards on posted/reversed documents are enforced in Module 01.
    }

    public function isPosted(): bool
    {
        return $this->getAttribute('status') === 'posted'
            || $this->getAttribute('posted_at') !== null;
    }

    public function isReversed(): bool
    {
        return $this->getAttribute('status') === 'reversed'
            || $this->getAttribute('reversed_at') !== null;
    }

    public function isImmutable(): bool
    {
        return $this->isPosted() || $this->isReversed();
    }

    public function canBePosted(): bool
    {
        return ! $this->isImmutable();
    }
}
