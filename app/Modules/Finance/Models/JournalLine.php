<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only double-entry journal line.
 *
 * @property int $id
 * @property int $journal_id
 * @property int $branch_id
 * @property int $account_id
 * @property int|null $cost_centre_id
 * @property string $debit
 * @property string $credit
 * @property string|null $party_type
 * @property int|null $party_id
 * @property string|null $memo
 * @property CarbonImmutable $created_at
 */
class JournalLine extends Model
{
    use BelongsToBranch;

    public const null UPDATED_AT = null;

    protected $table = 'journal_lines';

    protected $fillable = [
        'journal_id',
        'branch_id',
        'account_id',
        'cost_centre_id',
        'debit',
        'credit',
        'party_type',
        'party_id',
        'memo',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new ImmutableDocumentException('journal_lines is append-only and cannot be updated.');
        });

        static::deleting(static function (): void {
            throw new ImmutableDocumentException('journal_lines is append-only and cannot be deleted.');
        });
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
