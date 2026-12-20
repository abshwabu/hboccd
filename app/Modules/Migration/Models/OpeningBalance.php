<?php

namespace App\Modules\Migration\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Immutable go-live OpeningBalance document dated on the cut-over date.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $document_no
 * @property string $category
 * @property CarbonImmutable $cutover_date
 * @property string $natural_key
 * @property string $amount_etb
 * @property int $qty
 * @property string $status
 * @property array<string, mixed>|null $payload
 * @property int|null $posted_by
 * @property CarbonImmutable $posted_at
 */
class OpeningBalance extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_POSTED = 'posted';

    protected $table = 'opening_balances';

    protected $fillable = [
        'branch_id',
        'document_no',
        'category',
        'cutover_date',
        'natural_key',
        'amount_etb',
        'qty',
        'status',
        'payload',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'cutover_date' => 'immutable_date',
            'qty' => 'integer',
            'payload' => 'array',
            'posted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $doc): void {
            if ($doc->getOriginal('status') === self::STATUS_POSTED) {
                throw new ImmutableDocumentException("OpeningBalance [{$doc->document_no}] is posted and immutable.");
            }
        });

        static::deleting(static function (self $doc): void {
            if ($doc->getOriginal('status') === self::STATUS_POSTED) {
                throw new ImmutableDocumentException("OpeningBalance [{$doc->document_no}] is posted and cannot be deleted.");
            }
        });
    }
}
