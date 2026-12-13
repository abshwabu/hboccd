<?php

namespace App\Support\Concerns;

use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Retention enforcement: archive business records instead of hard-deleting them.
 *
 * @mixin Model
 */
trait Archivable
{
    public static function bootArchivable(): void
    {
        static::deleting(static function (): never {
            throw new ImmutableDocumentException('Hard deletes are prohibited on business tables. Use archive() instead.');
        });
    }

    public function archive(): static
    {
        $this->setAttribute('archived_at', CarbonImmutable::now('Africa/Addis_Ababa'));
        $this->save();

        return $this;
    }

    public function unarchive(): static
    {
        $this->setAttribute('archived_at', null);
        $this->save();

        return $this;
    }

    public function isArchived(): bool
    {
        return $this->getAttribute('archived_at') !== null;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('archived_at'));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeArchived(Builder $query): Builder
    {
        return $query->whereNotNull($this->qualifyColumn('archived_at'));
    }
}
